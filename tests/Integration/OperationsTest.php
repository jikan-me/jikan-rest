<?php

namespace Tests\Integration;

use App\Operations\Readiness;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

final class OperationsTest extends TestCase
{
    public function testDoctorChecksRequiredSettingsWithoutLeakingSecrets(): void
    {
        config(['database.default' => 'mongodb', 'app.key' => str_repeat('x', 32), 'jikan.db_port' => 27017, 'scout.driver' => 'null']);
        $this->artisan('jikan:doctor --config-only --json')->assertSuccessful();
        config(['app.key' => 'secret-value', 'jikan.db_port' => 70000]);
        $this->assertSame(1, Artisan::call('jikan:doctor --config-only --json'));
        $output = Artisan::output();
        $this->assertStringNotContainsString('secret-value', $output);
        $this->assertSame(['APP_KEY', 'DB_PORT'], json_decode($output, true)['invalid']);
    }

    public function testCheckHonorsChannelAndIgnoresDrafts(): void
    {
        config(['app.version' => '4.3.0', 'jikan.update_channel' => 'stable']);
        Http::fake(['api.github.com/*' => Http::response([
            ['tag_name' => 'v5.0.0', 'draft' => true, 'prerelease' => false],
            ['tag_name' => 'v4.4.0-beta.1', 'draft' => false, 'prerelease' => true],
            ['tag_name' => 'v4.3.0', 'draft' => false, 'prerelease' => false],
        ])]);
        $this->artisan('jikan:update')->assertExitCode(2);
        $this->artisan('jikan:update --check')->expectsOutputToContain('stable 4.3.0')->assertSuccessful();
        config(['jikan.update_channel' => 'beta']);
        $this->artisan('jikan:update --check')->expectsOutputToContain('beta 4.4.0-beta.1')->assertExitCode(1);
    }

    public function testPreviewOnlyReadsMigrations(): void
    {
        Http::preventStrayRequests();
        $this->artisan('jikan:update --preview')->expectsOutputToContain('Pending local migrations')->assertSuccessful();
        Http::assertNothingSent();
    }

    public function testPrometheusIsPrivateAndHasBoundedLabels(): void
    {
        config(['jikan.metrics_token' => null, 'jikan.metrics_store' => 'array']);
        $this->getJson('/metrics?format=prometheus')->assertNotFound();
        config(['jikan.metrics_token' => 'private']);
        $this->getJson('/metrics?format=prometheus')->assertUnauthorized();
        Cache::store('array')->put('jikan.metrics.search', ['document_gap' => ['Anime' => 2]]);
        $this->getJson('/v4/anime?ids=invalid-sensitive')->assertBadRequest();
        $this->withToken('private')->getJson('/metrics?format=prometheus')->assertOk()
            ->assertSee('jikan_requests_total{route="', false)->assertSee('jikan_search_document_gap{model="Anime"} 2', false)
            ->assertDontSee('invalid-sensitive')->assertDontSee('private');
    }

    public function testRequestLogsExcludeQueryAndAuth(): void
    {
        config(['jikan.request_json' => true, 'jikan.metrics_token' => null]);
        Log::spy();
        $r = $this->withToken('auth-secret')->getJson('/v4/anime?ids=query-secret')->assertBadRequest()->assertHeader('X-Request-ID');
        Log::shouldHaveReceived('info')->with('http.request', \Mockery::on(fn ($ctx) => $ctx['request_id'] === $r->headers->get('X-Request-ID') && $ctx['status'] === 400 && !str_contains(json_encode($ctx), 'secret')))->once();
    }

    public function testMetricsCorrelateValidTracesAndExposeSampledCounts(): void
    {
        config(['jikan.metrics_token' => 'private', 'jikan.metrics_store' => 'array']);
        $id = str_repeat('d', 32);
        $this->withHeader('traceparent', "00-$id-1111111111111111-01")->getJson('/v4/anime?ids=x')->assertHeader('X-Trace-ID', $id)->assertHeader('Server-Timing');
        $this->assertNotSame(str_repeat('0', 32), $this->withHeader('traceparent', '00-'.str_repeat('0', 32).'-1111111111111111-01')->getJson('/v4/anime?ids=x')->headers->get('X-Trace-ID'));
        $this->artisan('metrics:catalogue')->assertSuccessful();
        $this->withToken('private')->getJson('/metrics?format=prometheus')->assertOk()->assertSee('jikan_catalogue_records{family="anime"}', false)->assertSee('jikan_upstream_circuit_open')->assertDontSee($id);
    }

    public function testSqlAlsoChecksCacheQueueAndSearchConfiguration(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'queue.default' => 'missing', 'cache.default' => 'missing', 'scout.driver' => 'typesense', 'scout.typesense.client-settings.api_key' => '']);
        $issues = Readiness::invalid();
        foreach (['CACHE_STORE', 'QUEUE_CONNECTION', 'TYPESENSE_API_KEY'] as $key) {
            $this->assertContains($key, $issues);
        }
    }
}
