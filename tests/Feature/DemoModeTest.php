<?php

namespace Tests\Feature;

use App\Demo\DemoSandbox;
use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SendsStripeWebhooks;
use Tests\TestCase;

class DemoModeTest extends TestCase
{
    use RefreshDatabase, SendsStripeWebhooks;

    private string $path;

    private DemoSandbox $demo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = sys_get_temp_dir().'/worknest-demo-'.Str::random(8);
        config(['demo.path' => $this->path]);
    }

    protected function tearDown(): void
    {
        config(['database.default' => 'sqlite']);
        File::deleteDirectory($this->path);

        parent::tearDown();
    }

    public function test_demo_routes_and_commands_do_nothing_outside_demo_mode(): void
    {
        $this->post('/demo/login/administrateur')->assertNotFound();
        $this->post('/demo/reset')->assertNotFound();
        $this->artisan('demo:refresh')->assertFailed();
        $this->get('/spaces')->assertOk()->assertDontSee('demo-banner');
        $this->assertGuest();
    }

    public function test_browsing_uses_the_read_only_template(): void
    {
        $this->enableDemo();

        $this->get('/spaces')
            ->assertOk()
            ->assertSee('Espace de démonstration')
            ->assertSee('demo-banner')
            ->assertHeader('X-Robots-Tag', 'noindex')
            ->assertCookieMissing(DemoSandbox::COOKIE);

        $this->assertSame([], $this->sandboxes());

        $this->expectException(QueryException::class);
        Space::query()->update(['name' => 'Modifié']);
    }

    public function test_each_account_opens_its_own_area_in_one_click(): void
    {
        $this->enableDemo();

        $this->post('/demo/login/client')->assertRedirect('/spaces');
        $this->assertSame('test@example.com', auth()->user()->email);

        $this->newVisitor();
        $this->post('/demo/login/proprietaire')->assertRedirect('/admin');
        $this->assertSame('owner@worknest.com', auth()->user()->email);

        $this->newVisitor();
        $this->post('/demo/login/administrateur')->assertRedirect('/admin');
        $this->assertSame('admin@worknest.com', auth()->user()->email);

        $this->newVisitor();
        $this->post('/demo/login/inconnu')->assertNotFound();
    }

    public function test_visitors_can_sign_up_without_receiving_an_email(): void
    {
        $this->enableDemo();

        $this->post('/register', [
            'firstname' => 'Nouveau', 'lastname' => 'Visiteur', 'email' => 'visiteur@example.com',
            'password' => 'password', 'password_confirmation' => 'password',
        ])->assertRedirect('/spaces');

        $this->assertTrue(auth()->user()->hasVerifiedEmail());
    }

    public function test_changes_are_only_visible_to_their_author(): void
    {
        $this->enableDemo();
        $template = hash_file('sha256', $this->demo->templatePath());

        $first = $this->login('client');
        $this->withCookie(DemoSandbox::COOKIE, $first)
            ->patch('/profile', ['firstname' => 'Modifié', 'lastname' => 'Visiteur', 'email' => 'test@example.com'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Modifié', User::firstWhere('email', 'test@example.com')->firstname);

        $this->newVisitor();
        $second = $this->login('client');

        $this->assertNotSame($first, $second);
        $this->assertNotSame('Modifié', User::firstWhere('email', 'test@example.com')->firstname);
        $this->assertSame($template, hash_file('sha256', $this->demo->templatePath()));

        // The configured database has not been touched either
        $this->assertSame(0, DB::connection('sqlite')->table('users')->count());
    }

    public function test_a_session_is_not_accepted_with_another_copy(): void
    {
        $this->enableDemo();
        $this->login('client');
        $other = $this->demo->create();
        auth()->forgetGuards(); // each real request starts without a user in memory

        $this->withCookie(DemoSandbox::COOKIE, $other)->get('/profile')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_an_expired_demo_signs_the_visitor_out(): void
    {
        $this->enableDemo();
        $id = $this->login('client');

        touch("{$this->path}/sandboxes/{$id}.sqlite", now()->subMinutes(121)->getTimestamp());
        auth()->forgetGuards();

        $this->withCookie(DemoSandbox::COOKIE, $id)->get('/spaces')->assertOk()->assertSee('Votre démo a expiré');
        $this->assertGuest();

        $this->artisan('demo:prune')->assertSuccessful();
        $this->assertSame([], $this->sandboxes());
    }

    public function test_reset_deletes_the_copy(): void
    {
        $this->enableDemo();
        $id = $this->login('client');

        $this->withCookie(DemoSandbox::COOKIE, $id)
            ->post('/demo/reset')
            ->assertRedirect('/spaces')
            ->assertCookieExpired(DemoSandbox::COOKIE);

        $this->assertGuest();
        $this->assertSame([], $this->sandboxes());
    }

    public function test_the_cookie_cannot_point_to_another_file(): void
    {
        $this->enableDemo();

        $this->withCookie(DemoSandbox::COOKIE, '../template')->get('/spaces')->assertOk();
        $this->assertNull($this->demo->current());
        $this->assertFalse($this->demo->open('../template'));
    }

    public function test_the_number_of_copies_is_limited(): void
    {
        $this->enableDemo();
        config(['demo.max_sandboxes' => 2, 'demo.max_per_hour' => 3]);

        foreach (range(1, 3) as $ignored) {
            $this->newVisitor();
            $this->login('client');
        }

        $this->assertCount(2, $this->sandboxes());

        $this->newVisitor();
        $this->post('/demo/login/client')->assertTooManyRequests();
    }

    public function test_files_cannot_be_uploaded(): void
    {
        $this->enableDemo();

        $this->post(route('livewire.upload-file'))->assertForbidden();
        $this->assertSame([], $this->sandboxes());
    }

    public function test_only_stripe_test_keys_are_accepted(): void
    {
        config(['services.stripe.key' => 'pk_live_x', 'services.stripe.secret' => 'sk_live_x']);
        $this->enableDemo();
        $this->assertNull(config('services.stripe.key'));
        $this->assertNull(config('services.stripe.secret'));

        config(['services.stripe.key' => 'pk_test_x', 'services.stripe.secret' => 'sk_test_x']);
        $this->demo->configure();
        $this->assertSame('sk_test_x', config('services.stripe.secret'));
    }

    public function test_the_stripe_webhook_updates_the_right_copy(): void
    {
        $this->configureStripe();
        $this->enableDemo();
        [$paying, $other] = [$this->demo->create(), $this->demo->create()];

        foreach ([$paying, $other] as $id) {
            $this->demo->open($id);
            Reservation::factory()->pending()->create(['total_price' => 20, 'stripe_payment_intent_id' => 'pi_1']);
        }

        $this->demo->useTemplate();
        $this->sendPaymentWebhook($paying)->assertOk();
        $this->sendPaymentWebhook((string) Str::uuid())->assertOk()->assertJson(['status' => 'ignored']);

        $this->demo->open($paying);
        $this->assertSame('PAID', Reservation::sole()->status);
        $this->demo->open($other);
        $this->assertSame('PENDING', Reservation::sole()->status);
    }

    public function test_sample_reservations_can_be_cancelled_with_a_simulated_refund(): void
    {
        $this->enableDemo();
        $id = $this->login('client');
        $reservation = Reservation::factory()->paid()->create([
            'user_id' => auth()->id(),
            'start_datetime' => now()->addDays(3)->setTime(10, 0),
        ]);

        $this->withCookie(DemoSandbox::COOKIE, $id)->post("/reservations/{$reservation->id}/cancel")->assertSessionHas('success');

        $this->assertSame('CANCELLED', $reservation->refresh()->status);
        $this->assertSame('succeeded', $reservation->refund_status);
    }

    public function test_nothing_leaves_the_demo(): void
    {
        config(['mail.default' => 'smtp', 'queue.default' => 'redis', 'session.driver' => 'database', 'cache.default' => 'database']);
        $this->enableDemo();

        $this->assertSame('array', config('mail.default'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('file', config('session.driver'));
        $this->assertSame('file', config('cache.default'));
        $this->assertSame(DemoSandbox::CONNECTION, config('database.default'));
    }

    /**
     * Switch the running application to demo mode, with a small template.
     */
    private function enableDemo(): void
    {
        config(['demo.enabled' => true]);
        $this->demo = app(DemoSandbox::class);

        File::ensureDirectoryExists($this->path);
        touch($this->demo->templatePath());
        $this->demo->configure();
        config(['database.connections.demo.pragmas' => ['query_only' => 'OFF']]);
        DB::purge('demo');

        Artisan::call('migrate', ['--database' => 'demo', '--force' => true]);
        Artisan::call('db:seed', ['--class' => 'RolesAndPermissionsSeeder', '--force' => true]);

        foreach (['client' => 'user', 'proprietaire' => 'owner', 'administrateur' => 'admin'] as $account => $role) {
            User::factory()->create(['email' => config("demo.accounts.{$account}.email")])->assignRole($role);
        }

        Space::factory()->create(['name' => 'Espace de démonstration', 'status' => 'AVAILABLE']);
        $this->demo->useTemplate();
    }

    private function sendPaymentWebhook(string $sandbox): TestResponse
    {
        return $this->sendWebhook('payment_intent.succeeded', [
            'id' => 'pi_1',
            'object' => 'payment_intent',
            'status' => 'succeeded',
            'amount_received' => 2000,
            'currency' => 'eur',
            'metadata' => ['demo_sandbox' => $sandbox],
        ]);
    }

    private function login(string $account): string
    {
        $this->post("/demo/login/{$account}")->assertRedirect();

        return $this->demo->current();
    }

    private function newVisitor(): void
    {
        auth()->forgetGuards();
        session()->flush();
        $this->defaultCookies = [];
    }

    /**
     * @return list<string>
     */
    private function sandboxes(): array
    {
        return glob($this->path.'/sandboxes/*.sqlite') ?: [];
    }
}
