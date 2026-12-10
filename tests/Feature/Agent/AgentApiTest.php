<?php

use App\Enums\WebsiteFilter;
use App\Jobs\AuditLeadWebsite;
use App\Jobs\GenerateLeadSite;
use App\Jobs\RunLeadSearch;
use App\Models\AgentToken;
use App\Models\Lead;
use App\Models\LeadSearch;
use App\Models\Site;
use App\Models\Team;
use App\Models\User;
use App\Services\Agent\AgentTokenService;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config(['admin.emails' => ['boss@example.test'], 'inertia.ssr.enabled' => false]);

    $this->team = Team::factory()->create();
    $this->admin = User::factory()->create(['email' => 'boss@example.test']);
    $issued = app(AgentTokenService::class)->issue($this->team, $this->admin, 'Demo', [
        'max_lead_searches' => 2,
        'max_audits' => 2,
        'max_site_generations' => 1,
        'expires_at' => null,
    ]);
    $this->token = $issued['token'];
    $this->plain = $issued['plain'];
});

/** Send a request as the agent, with its key. */
function agentRequest(string $plain): object
{
    return test()->withHeader('Authorization', 'Bearer '.$plain);
}

test('a request without a valid agent key is refused', function () {
    $this->postJson('/api/agent/lead-searches', ['keyword' => 'Dentist', 'location' => 'Austin, TX'])
        ->assertUnauthorized();

    $this->withHeader('Authorization', 'Bearer mma_wrongkey')
        ->postJson('/api/agent/lead-searches', ['keyword' => 'Dentist', 'location' => 'Austin, TX'])
        ->assertUnauthorized();
});

test('a revoked or expired key is refused', function () {
    $this->token->forceFill(['revoked_at' => now()])->save();
    agentRequest($this->plain)->postJson('/api/agent/lead-searches', ['keyword' => 'Dentist', 'location' => 'Austin, TX'])
        ->assertUnauthorized();

    $this->token->forceFill(['revoked_at' => null, 'expires_at' => now()->subDay()])->save();
    agentRequest($this->plain)->postJson('/api/agent/lead-searches', ['keyword' => 'Dentist', 'location' => 'Austin, TX'])
        ->assertUnauthorized();
});

test('the key is stored only as a hash', function () {
    expect($this->token->fresh()->token_hash)->not->toBe($this->plain)
        ->and(AgentToken::query()->where('token_hash', $this->plain)->exists())->toBeFalse();
});

test('a lead search starts for the key’s workspace and uses one search from the allowance', function () {
    Queue::fake();

    agentRequest($this->plain)->postJson('/api/agent/lead-searches', [
        'keyword' => 'Dentist',
        'location' => 'Austin, TX',
        'max_results' => 5,
    ])->assertStatus(202)->assertJsonPath('status', 'pending');

    $search = LeadSearch::query()->where('team_id', $this->team->id)->firstOrFail();
    expect($search->keyword)->toBe('Dentist')
        ->and($search->website_filter)->toBe(WebsiteFilter::AllPlaces);
    Queue::assertPushed(RunLeadSearch::class);
    expect($this->token->fresh()->lead_searches_used)->toBe(1);
});

test('lead searches stop once the allowance is spent', function () {
    Queue::fake();
    $this->token->forceFill(['lead_searches_used' => 2])->save();

    agentRequest($this->plain)->postJson('/api/agent/lead-searches', ['keyword' => 'Dentist', 'location' => 'Austin, TX'])
        ->assertStatus(429);
    Queue::assertNotPushed(RunLeadSearch::class);
});

test('an agent cannot see a business from another workspace', function () {
    $other = Lead::factory()->create(['team_id' => Team::factory()->create()->id]);

    agentRequest($this->plain)->getJson("/api/agent/leads/{$other->id}")->assertNotFound();
    agentRequest($this->plain)->postJson("/api/agent/leads/{$other->id}/audit")->assertNotFound();
});

test('a business with no website is not audited, and no audit is used', function () {
    Queue::fake();
    $lead = Lead::factory()->create(['team_id' => $this->team->id, 'website' => null]);

    agentRequest($this->plain)->postJson("/api/agent/leads/{$lead->id}/audit")
        ->assertStatus(422)
        ->assertJsonPath('has_website', false);

    Queue::assertNotPushed(AuditLeadWebsite::class);
    expect($this->token->fresh()->audits_used)->toBe(0);
});

test('a website audit is queued and the lead shows its status', function () {
    Queue::fake();
    $lead = Lead::factory()->create(['team_id' => $this->team->id, 'website' => 'https://example-dentist.test']);

    agentRequest($this->plain)->postJson("/api/agent/leads/{$lead->id}/audit")->assertStatus(202);

    Queue::assertPushed(AuditLeadWebsite::class);
    expect($this->token->fresh()->audits_used)->toBe(1);
});

test('a site preview is built once the key allows it, and a second build is refused', function () {
    Queue::fake();
    $lead = Lead::factory()->create(['team_id' => $this->team->id, 'website' => null]);

    agentRequest($this->plain)->postJson("/api/agent/leads/{$lead->id}/generate-site")->assertStatus(202);
    Queue::assertPushed(GenerateLeadSite::class);
    expect($this->token->fresh()->site_generations_used)->toBe(1);

    $other = Lead::factory()->create(['team_id' => $this->team->id]);
    agentRequest($this->plain)->postJson("/api/agent/leads/{$other->id}/generate-site")->assertStatus(429);
});

test('the pitch is a draft built from facts, with the preview link, and nothing is sent', function () {
    $lead = Lead::factory()->create([
        'team_id' => $this->team->id,
        'name' => 'Austin Smile Dental',
        'website' => 'https://austin-smile.test',
        'website_audit' => [
            'error' => null,
            'score' => 40,
            'checks' => [
                ['key' => 'https', 'label' => 'HTTPS', 'status' => 'fail', 'detail' => 'The site does not use HTTPS.'],
                ['key' => 'title', 'label' => 'Title', 'status' => 'pass', 'detail' => 'Title is set.'],
            ],
        ],
    ]);
    $site = Site::factory()->create(['lead_id' => $lead->id, 'slug' => 'austin-smile-preview']);

    agentRequest($this->plain)->postJson("/api/agent/leads/{$lead->id}/pitch")
        ->assertOk()
        ->assertJsonPath('draft', true)
        ->assertJsonPath('sent', false)
        ->assertJsonPath('points.0', 'The site does not use HTTPS.')
        ->assertJsonPath('preview_url', fn ($url) => str_ends_with($url, '/austin-smile-preview'))
        ->assertJsonPath('hero.headline', $site->content['headline'])
        ->assertJsonPath('hero.accent', $site->content['accent']);

    agentRequest($this->plain)->getJson("/api/agent/leads/{$lead->id}")
        ->assertOk()
        ->assertJsonPath('site.hero.headline', $site->content['headline']);
});

test('the admin issues a key once, and a non-admin cannot', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('admin.agent-tokens.store'), ['team_id' => $this->team->id, 'name' => 'Nope', 'max_lead_searches' => 1, 'max_audits' => 1, 'max_site_generations' => 1])
        ->assertForbidden();

    $this->actingAs($this->admin)
        ->post(route('admin.agent-tokens.store'), ['team_id' => $this->team->id, 'name' => 'Agentplace', 'max_lead_searches' => 3, 'max_audits' => 4, 'max_site_generations' => 2])
        ->assertRedirect();

    expect(AgentToken::query()->where('name', 'Agentplace')->where('max_audits', 4)->exists())->toBeTrue();
});

test('the admin revokes a key and the agent is refused', function () {
    $this->actingAs($this->admin)->delete(route('admin.agent-tokens.revoke', $this->token))->assertRedirect();

    expect($this->token->fresh()->revoked_at)->not->toBeNull();
    agentRequest($this->plain)->getJson('/api/agent/lead-searches/1')->assertUnauthorized();
});

test('the admin deletes only a revoked key', function () {
    $this->actingAs($this->admin)->delete(route('admin.agent-tokens.destroy', $this->token))->assertRedirect();
    expect($this->token->fresh())->not->toBeNull();

    $this->token->forceFill(['revoked_at' => now()])->save();
    $this->actingAs($this->admin)->delete(route('admin.agent-tokens.destroy', $this->token))->assertRedirect();
    expect($this->token->fresh())->toBeNull();
});

test('a missing record says only that it was not found', function () {
    agentRequest($this->plain)->getJson('/api/agent/lead-searches/999999')
        ->assertNotFound()
        ->assertJsonPath('message', 'Not found.');
});

test('the pitch uses the short business name, its real rating and the audit warnings when nothing failed', function () {
    $lead = Lead::factory()->create([
        'team_id' => $this->team->id,
        'name' => 'Healing Tooth - Comprehensive Family Dentistry & Orthodontics',
        'website' => 'https://healing-tooth.test',
        'rating' => 5,
        'reviews_count' => 306,
        'website_audit' => [
            'error' => null,
            'score' => 85,
            'checks' => [
                ['key' => 'images', 'label' => 'Images', 'status' => 'warn', 'detail' => '5 of 15 images have no alt text.'],
                ['key' => 'title', 'label' => 'Title', 'status' => 'pass', 'detail' => 'Title is set.'],
            ],
        ],
    ]);

    $response = agentRequest($this->plain)->postJson("/api/agent/leads/{$lead->id}/pitch")
        ->assertOk()
        ->assertJsonPath('business_name', 'Healing Tooth')
        ->assertJsonPath('points', ['5 of 15 images have no alt text.'])
        ->assertJsonPath('sent', false);

    expect($response->json('body'))
        ->toStartWith('Hi Healing Tooth team,')
        ->toContain('Your 5-star rating from 306 Google reviews')
        ->not->toContain('Title is set.');
});

test('the pitch for a business with no website says so and invents nothing else', function () {
    $lead = Lead::factory()->create([
        'team_id' => $this->team->id,
        'name' => 'Finch Janice M DDS',
        'website' => null,
        'rating' => 2.5,
        'reviews_count' => 2,
    ]);

    $response = agentRequest($this->plain)->postJson("/api/agent/leads/{$lead->id}/pitch")->assertOk();

    expect($response->json('points'))->toHaveCount(1)
        ->and($response->json('points.0'))->toContain('couldn’t find a website for Finch Janice M DDS')
        ->and($response->json('body'))->not->toContain('rating')
        ->and($response->json('body'))->not->toContain('current site')
        ->and($response->json('preview_url'))->toBeNull();
});
