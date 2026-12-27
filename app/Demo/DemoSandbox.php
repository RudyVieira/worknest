<?php

namespace App\Demo;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Gives each demo visitor a private, temporary copy of the sample database.
 */
class DemoSandbox
{
    public const string CONNECTION = 'demo';

    public const string COOKIE = 'demo_sandbox';

    public const string SESSION_KEY = 'demo_sandbox';

    private ?string $current = null;

    public function enabled(): bool
    {
        return (bool) config('demo.enabled');
    }

    /**
     * Cut the application off from anything real, whatever the environment says.
     */
    public function configure(): void
    {
        config([
            'database.default' => self::CONNECTION,
            'database.connections.'.self::CONNECTION => [
                'driver' => 'sqlite',
                'database' => $this->templatePath(),
                'prefix' => '',
                'foreign_key_constraints' => true,
                'busy_timeout' => 5000,
                'pragmas' => ['query_only' => 'ON'],
            ],
            'mail.default' => 'array',
            'queue.default' => 'sync', // a worker would not know the visitor's database
            'permission.cache.store' => 'array', // never shared between visitors
            'invoicing.seller' => [
                'name' => 'WorkNest Démo',
                'legal' => 'Société fictive',
                'address' => '1 rue de l\'Exemple, 75000 Paris',
                'siret' => '000 000 000 00000',
                'vat_number' => 'FR00 000000000',
                'email' => 'facturation@example.com',
            ],
        ]);

        // These drivers would store sessions and cache in the visitors' databases
        if (config('session.driver') === 'database') {
            config(['session.driver' => 'file']);
        }

        if (config('cache.default') === 'database') {
            config(['cache.default' => 'file']);
        }

        if (! $this->hasTestStripeKeys()) {
            config(['services.stripe.key' => null, 'services.stripe.secret' => null]);
        }
    }

    /**
     * Identifier of the visitor's copy, or null when browsing the template.
     */
    public function current(): ?string
    {
        return $this->current;
    }

    /**
     * Browse the sample data without being able to change it.
     */
    public function useTemplate(): void
    {
        $this->current = null;
        $this->connect($this->templatePath(), readOnly: true);
    }

    /**
     * Switch to an existing copy. Returns false if it is unknown or has expired.
     */
    public function open(?string $id): bool
    {
        if (! $this->exists($id)) {
            return false;
        }

        touch($this->sandboxPath($id)); // postpones its expiry
        $this->current = $id;
        $this->connect($this->sandboxPath($id));

        return true;
    }

    public function create(): string
    {
        $this->makeRoom();

        $id = (string) Str::uuid();
        $path = $this->sandboxPath($id);

        File::ensureDirectoryExists(dirname($path));

        if (! copy($this->templatePath(), $path)) {
            throw new RuntimeException('Unable to create the demo database. Run "php artisan demo:refresh".');
        }

        $this->open($id);

        return $id;
    }

    public function exists(?string $id): bool
    {
        return $id !== null
            && Str::isUuid($id)
            && is_file($this->sandboxPath($id))
            && filemtime($this->sandboxPath($id)) >= $this->expiryLimit();
    }

    public function delete(string $id): void
    {
        if (! Str::isUuid($id)) {
            return;
        }

        if ($this->current === $id) {
            $this->useTemplate();
        }

        File::delete([$this->sandboxPath($id), $this->sandboxPath($id).'-journal']);
    }

    /**
     * Delete expired copies.
     */
    public function prune(): int
    {
        $expired = array_filter($this->files(), fn (string $file): bool => filemtime($file) < $this->expiryLimit());

        File::delete($expired);

        return count($expired);
    }

    /**
     * Rebuild the sample database, so that its dates stay current. Visitors keep their copies.
     */
    public function refreshTemplate(): void
    {
        $building = $this->templatePath().'.building';

        File::ensureDirectoryExists(dirname($building));
        File::delete($building);
        touch($building);

        $this->connect($building);

        Artisan::call('migrate', ['--database' => self::CONNECTION, '--force' => true]);
        Artisan::call('db:seed', ['--database' => self::CONNECTION, '--force' => true]);

        DB::statement('VACUUM');
        DB::purge(self::CONNECTION);

        // rename() is atomic: visitors see either the old template or the new one
        rename($building, $this->templatePath());

        $this->useTemplate();
    }

    public function templatePath(): string
    {
        return config('demo.path').'/template.sqlite';
    }

    private function sandboxPath(string $id): string
    {
        return config('demo.path')."/sandboxes/{$id}.sqlite";
    }

    private function connect(string $path, bool $readOnly = false): void
    {
        config([
            'database.connections.'.self::CONNECTION.'.database' => $path,
            'database.connections.'.self::CONNECTION.'.pragmas' => ['query_only' => $readOnly ? 'ON' : 'OFF'],
        ]);

        DB::purge(self::CONNECTION);
    }

    /**
     * Keep disk usage bounded, even if someone creates copies in a loop.
     */
    private function makeRoom(): void
    {
        $max = max(1, (int) config('demo.max_sandboxes'));

        if (count($this->files()) < $max) {
            return;
        }

        $this->prune();

        $files = $this->files();
        usort($files, fn (string $a, string $b): int => filemtime($a) <=> filemtime($b));

        File::delete(array_slice($files, 0, max(0, count($files) - $max + 1)));
    }

    /**
     * @return list<string>
     */
    private function files(): array
    {
        clearstatcache();

        return glob(config('demo.path').'/sandboxes/*.sqlite') ?: [];
    }

    private function expiryLimit(): int
    {
        return now()->subMinutes((int) config('demo.lifetime'))->getTimestamp();
    }

    private function hasTestStripeKeys(): bool
    {
        return str_starts_with((string) config('services.stripe.key'), 'pk_test_')
            && Str::startsWith((string) config('services.stripe.secret'), ['sk_test_', 'rk_test_']);
    }
}
