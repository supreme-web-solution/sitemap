<?php

namespace App\Services\Messaging;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Unipile: links a customer's own WhatsApp (QR code scan) and sends from it.
 */
class UnipileClient
{
    public static function configured(): bool
    {
        return filled(config('services.unipile.api_key'));
    }

    /**
     * A one-time link where the customer scans the QR code with WhatsApp > Linked devices.
     *
     * @return array{url: string}
     *
     * @throws MessagingException
     */
    public function whatsappConnectLink(string $redirectUri, string $state): array
    {
        $result = $this->request('post', '/auth/link', [
            'providers' => 'whatsapp',
            'expires_on' => now()->utc()->addHours(2)->format('Y-m-d\TH:i:s.v\Z'),
            'redirect_uri' => $redirectUri,
            'state' => $state,
        ]);

        $url = (string) ($result['link'] ?? $result['url'] ?? $result['hosted_url'] ?? '');

        if ($url === '') {
            throw new MessagingException(__('WhatsApp could not be connected right now. Try again in a moment.'));
        }

        return ['url' => $url];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws MessagingException
     */
    public function account(string $accountId): array
    {
        return $this->request('get', '/accounts/'.rawurlencode($accountId));
    }

    public function deleteAccount(string $accountId): void
    {
        try {
            $this->request('delete', '/accounts/'.rawurlencode($accountId));
        } catch (MessagingException) {
            // Already gone on their side, or unreachable: the team is disconnected here either way.
        }
    }

    /**
     * Send a text, opening the chat if there is none yet.
     *
     * @return array{id: string|null, conversationId: string|null}
     *
     * @throws MessagingException
     */
    public function sendWhatsAppText(string $accountId, string $e164, string $text, ?string $chatId): array
    {
        $account = '/'.rawurlencode($accountId);

        $result = $chatId !== null && $chatId !== ''
            ? $this->request('post', $account.'/chats/'.rawurlencode($chatId).'/messages/send', ['text' => $text], sending: true)
            : $this->request('post', $account.'/chats/send', [
                'text' => $text,
                'users_ids' => ltrim($e164, '+').'@s.whatsapp.net',
            ], sending: true);

        // The message is already delivered at this point, so reading the answer must never throw.
        $conversation = $this->firstText($result, ['chat_id', 'chat.id', 'chat_provider_id', 'id']) ?? ($chatId !== null && $chatId !== '' ? $chatId : null);

        return [
            'id' => $this->firstText($result, ['message_id', 'message.id', 'last_message.id', 'provider_id']),
            'conversationId' => $conversation,
        ];
    }

    /**
     * The first of the given keys that holds a plain text or number value.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $keys
     */
    private function firstText(array $data, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = Arr::get($data, $key);

            if ((is_string($value) && $value !== '') || is_int($value)) {
                return (string) $value;
            }
        }

        return null;
    }

    /**
     * Check a webhook body against the shared secret.
     */
    public static function validSignature(string $header, string $rawBody): bool
    {
        $secret = (string) config('services.unipile.webhook_secret', '');

        // Without a secret configured the webhook is accepted unsigned, so events keep flowing.
        if ($secret === '') {
            return true;
        }

        if ($header === '') {
            return false;
        }

        if (str_contains($header, 'v0=')) {
            $parts = [];

            foreach (explode(',', $header) as $part) {
                $segments = explode('=', $part, 2);

                if (count($segments) === 2) {
                    $parts[trim($segments[0])] = trim($segments[1]);
                }
            }

            $timestamp = (string) ($parts['t'] ?? '');
            $received = (string) ($parts['v0'] ?? '');

            return $timestamp !== '' && $received !== ''
                && hash_equals(hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret), $received);
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), $header);
    }

    private function http(int $timeout = 30): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.unipile.base_url'), '/'))
            ->withHeaders(['X-API-KEY' => (string) config('services.unipile.api_key')])
            ->acceptJson()
            ->asJson()
            ->timeout($timeout);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws MessagingException
     */
    private function request(string $method, string $path, array $payload = [], bool $sending = false): array
    {
        if (! self::configured()) {
            throw new MessagingException(__('Messaging is not available right now. Try again later.'));
        }

        $started = microtime(true);

        try {
            $response = $method === 'get' ? $this->http()->get($path, $payload) : $this->http($sending ? 90 : 30)->{$method}($path, $payload);
        } catch (ConnectionException $exception) {
            Log::warning('[WhatsApp] Unipile request did not finish', ['path' => $path, 'sending' => $sending, 'error' => $exception->getMessage()]);

            // A send that timed out may still have been delivered, so trying again could message the person twice.
            throw $sending
                ? new MessagingException(__('We could not confirm this message was delivered. Check WhatsApp before sending it again.'))
                : new MessagingException(__('The messaging service could not be reached.'), retryable: true);
        }

        if ($sending) {
            Log::info('[WhatsApp] send answered', ['path' => $path, 'status' => $response->status(), 'seconds' => round(microtime(true) - $started, 1), 'keys' => array_keys((array) $response->json())]);
        }

        $this->check($response);

        return (array) $response->json();
    }

    /**
     * @throws MessagingException
     */
    private function check(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        Log::warning('[WhatsApp] Unipile request failed', ['url' => $response->effectiveUri()?->getPath(), 'status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);

        $detail = (string) ($response->json('detail') ?? $response->json('title') ?? $response->json('message') ?? 'Request failed');

        throw match (true) {
            $response->status() === 401 => new MessagingException(__('The messaging API key was rejected.')),
            $response->status() === 404 => new MessagingException(__('This WhatsApp connection is gone. Reconnect it on the Messaging page.')),
            $response->status() === 429, $response->serverError() => new MessagingException($detail, retryable: true),
            default => new MessagingException($detail),
        };
    }
}
