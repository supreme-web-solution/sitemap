<?php

namespace App\Services\Voice;

use App\Models\VoiceNumberOrder;
use App\Models\VoicePhoneNumber;
use Illuminate\Http\Client\ConnectionException;
use RuntimeException;
use Throwable;

/**
 * Connects a Zernio phone number to Retell:
 * create SIP trunk (inbound host = Retell) -> attach the number -> import it into Retell
 * using Zernio's termination URI and digest credentials.
 */
class VoiceNumberService
{
    public function __construct(
        private readonly ZernioVoiceClient $zernio,
        private readonly VoiceProviderInterface $provider,
    ) {}

    /**
     * Free numbers this customer can pick (this app's, not used or claimed by another workspace).
     *
     * @return list<array{e164: string, country: string}>
     */
    public function freeNumbers(int $teamId): array
    {
        $this->requireConfigured();
        // A number another workspace paid for stays theirs, even while its setup has failed.
        $taken = VoicePhoneNumber::query()
            ->where(fn ($q) => $q->whereIn('status', ['active', 'connecting'])->orWhere('team_id', '!=', $teamId))
            ->pluck('e164')->all();

        return array_values(collect($this->appNumbers($teamId))
            ->reject(fn ($n) => in_array($n['e164'], $taken, true))
            ->map(fn ($n) => ['e164' => $n['e164'], 'country' => $n['country']])
            ->all());
    }

    /** Connect a free number; the carrier ID is looked up automatically. */
    public function connectFree(int $teamId, string $e164, ?string $label = null): VoicePhoneNumber
    {
        $this->requireConfigured();
        $this->assertCanAdd($teamId, $e164);

        $match = collect($this->appNumbers($teamId))->firstWhere('e164', $e164);
        if (! $match) {
            throw new NumberSetupException('That number is not available. Pick one from the list.');
        }

        return $this->connect($teamId, $e164, $match['id'], $label);
    }

    /** @return list<array{e164: string, locality: ?string}> */
    public function search(string $country, ?string $areaCode): array
    {
        $this->requireConfigured();

        return $this->zernio->searchAvailable($country, $areaCode);
    }

    /**
     * Get a brand-new number, then connect it.
     *
     * @param  bool  $another  confirmed after the carrier reported a purchase minutes earlier
     */
    public function buyAndConnect(int $teamId, string $e164, string $country, ?string $label = null, bool $another = false): VoicePhoneNumber
    {
        $this->requireConfigured();
        if (! config('ai_calling.numbers.allow_purchase')) {
            throw new NumberSetupException('Getting new numbers is not enabled. Pick one from the list or contact support.');
        }
        $this->assertCanAdd($teamId, $e164);
        // The carrier refuses to sell one exact number where it needs documents first.
        if (rescue(fn () => $this->zernio->needsDocuments($country), false)) {
            throw new NumberSetupException('Numbers in that country need an identity check first. Choose the country again and select "Start identity check".');
        }

        try {
            $bought = $this->zernio->purchase($e164, $country, 'mapmatic-team'.$teamId.'-'.sha1($e164), $another);
        } catch (ConnectionException $e) {
            // No reply does not mean no sale: carry on if the number is already ours.
            report($e);
            $match = rescue(fn () => collect($this->appNumbers($teamId))->firstWhere('e164', $e164));
            if (! $match) {
                throw new NumberSetupException('Getting your number is taking longer than usual. Wait a minute, refresh this page and look under "Pick a number" before getting another one.');
            }
            $bought = ['id' => $match['id'], 'e164' => $e164];
        }
        if (isset($bought['kyc_url'])) {
            throw new NumberSetupException('That number needs an identity check first. Please contact support to get one.');
        }

        return $this->connect($teamId, $bought['e164'], $bought['id'], $label);
    }

    /**
     * Carrier numbers that belong to this app, leaving out any registered with
     * another workspace's identity documents.
     *
     * @return list<array{id: string, e164: string, country: string, intent: string}>
     */
    private function appNumbers(int $teamId): array
    {
        $numbers = $this->zernio->listNumbers(
            array_values(VoicePhoneNumber::query()->whereNotNull('zernio_number_id')->pluck('zernio_number_id')->map(fn ($id) => (string) $id)->all()),
        );
        $prefix = VoiceNumberOrderService::INTENT_PREFIX;

        return array_values(array_filter(
            $numbers,
            fn (array $n) => ! str_starts_with($n['intent'], $prefix) || str_starts_with($n['intent'], $prefix.$teamId.'-'),
        ));
    }

    /**
     * Refuses a number another workspace holds, one past the plan limit, or one the credits cannot cover.
     *
     * @param  string|null  $e164  null when the number is not known yet
     */
    public function assertCanAdd(int $teamId, ?string $e164 = null): void
    {
        if ($e164 !== null && VoicePhoneNumber::query()->where('e164', $e164)->where('team_id', '!=', $teamId)->exists()) {
            throw new NumberSetupException('That number is already in use.');
        }

        // Numbers still in an identity check have a place reserved.
        $mine = VoicePhoneNumber::query()->where('team_id', $teamId)->where('status', 'active')->where('e164', '!=', (string) $e164)->count()
            + VoiceNumberOrder::query()->where('team_id', $teamId)->open()->count();
        $limits = app(AiCallingSettings::class)->forTeam($teamId);
        if ($mine >= $limits['max_numbers']) {
            throw new NumberSetupException('You have reached the number limit for your plan.');
        }

        $fee = (float) config('ai_calling.numbers.monthly_fee_credits');
        $credits = app(VoiceCredits::class);
        if ($fee > 0 && ! $limits['unlimited'] && $credits->balance($teamId) < $fee) {
            throw new NumberSetupException('A number costs '.rtrim(rtrim(number_format($fee, 2), '0'), '.').' credits a month. Add credits first, then get your number.');
        }
    }

    private function requireConfigured(): void
    {
        if (! $this->zernio->configured() || ! $this->provider->configured()) {
            throw new RuntimeException('Voice providers are not configured.');
        }
    }

    public function connect(int $teamId, string $e164, string $zernioNumberId, ?string $label = null, ?string $outboundAgentId = null): VoicePhoneNumber
    {
        if (! $this->zernio->configured() || ! $this->provider->configured()) {
            throw new RuntimeException('Zernio and Retell API keys must both be configured.');
        }

        $number = VoicePhoneNumber::query()->updateOrCreate(
            ['team_id' => $teamId, 'e164' => $e164],
            ['label' => $label, 'zernio_number_id' => $zernioNumberId, 'status' => 'connecting', 'last_error' => null],
        );

        $attached = false;
        try {
            $this->zernio->disableCalling($zernioNumberId);
            $trunk = $this->zernio->createRetellTrunk('MapMatic '.$e164);
            $this->zernio->attachNumberToTrunk($zernioNumberId, $trunk['id']);
            $attached = true;
            $this->provider->importNumber($e164, $trunk['termination_uri'], $trunk['username'], $trunk['password'], $outboundAgentId);

            $number->forceFill(['zernio_trunk_id' => $trunk['id'], 'status' => 'active'])->save();
            app(VoiceCredits::class)->chargeNumberFee($number);
        } catch (Throwable $e) {
            // Free the number again so setting it up can simply be retried.
            if ($attached) {
                rescue(fn () => $this->zernio->detachNumberFromTrunk($zernioNumberId));
            }
            $number->forceFill(['status' => 'error', 'last_error' => mb_substr($e->getMessage(), 0, 500)])->save();
            throw $e;
        }

        return $number->refresh();
    }
}
