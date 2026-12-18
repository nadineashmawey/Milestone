<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Signing in on GitHub and reading private repositories (FR-101). Milestone is registered there as an app that can only
 * read, and only the repositories their owner picks. Nobody's GitHub access is stored: a person's token is used once to
 * see who they are and what they can open, then revoked, and commits are read with a key that lasts an hour.
 */
class GithubApp
{
    public const PERMISSIONS = ['contents' => 'read', 'metadata' => 'read'];

    public function configured(): bool
    {
        return collect(['client_id', 'client_secret', 'slug', 'private_key'])->every(fn ($key) => filled(config("services.github.$key")));
    }

    public function signInUrl(string $state, string $verifier, string $callback): string
    {
        return 'https://github.com/login/oauth/authorize?'.http_build_query([
            'client_id' => config('services.github.client_id'),
            'redirect_uri' => $callback,
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]);
    }

    /** Where the owner of a repository lets Milestone read it, or changes which ones it may read. */
    public function accessUrl(): string
    {
        return 'https://github.com/apps/'.config('services.github.slug').'/installations/new';
    }

    /** A token for the person who just came back from GitHub. */
    public function token(string $code, string $verifier, string $callback): string
    {
        $token = $this->http()->baseUrl('https://github.com')->asForm()->post('/login/oauth/access_token', [
            'client_id' => config('services.github.client_id'),
            'client_secret' => config('services.github.client_secret'),
            'code' => $code,
            'redirect_uri' => $callback,
            'code_verifier' => $verifier,
        ])->throw()->json('access_token');

        return is_string($token) && $token !== '' ? $token : throw new RuntimeException('GitHub did not accept the sign-in.');
    }

    public function username(string $token): string
    {
        return (string) $this->http()->withToken($token)->get('/user')->throw()->json('login');
    }

    /**
     * The repositories that both this person and Milestone may read.
     *
     * @return list<array{name: string, private: bool, installation: int, branch: string}>
     */
    public function repositories(string $token): array
    {
        $found = [];
        $installations = $this->http()->withToken($token)->get('/user/installations', ['per_page' => 100])->throw()->json('installations') ?? [];
        foreach (array_slice($installations, 0, 10) as $installation) {
            if (! empty($installation['suspended_at'])) {
                continue;
            }
            for ($page = 1; $page <= 3; $page++) {
                $repositories = $this->http()->withToken($token)->get("/user/installations/{$installation['id']}/repositories", ['per_page' => 100, 'page' => $page])->throw()->json('repositories') ?? [];
                foreach ($repositories as $repository) {
                    $found[$repository['full_name']] = ['name' => $repository['full_name'], 'private' => (bool) $repository['private'],
                        'installation' => (int) $installation['id'], 'branch' => (string) ($repository['default_branch'] ?? '')];
                }
                if (count($repositories) < 100) {
                    break;
                }
            }
        }
        ksort($found, SORT_NATURAL | SORT_FLAG_CASE);

        return array_values($found);
    }

    /** Gives the person's token back. It would stop working by itself, so a failure here is fine. */
    public function forget(string $token): void
    {
        try {
            $this->http()->withBasicAuth(config('services.github.client_id'), config('services.github.client_secret'))
                ->delete('/applications/'.config('services.github.client_id').'/token', ['access_token' => $token]);
        } catch (Throwable) {
        }
    }

    /** A key that can read this one repository, for an hour. */
    public function repositoryToken(int $installation, string $repository): string
    {
        return (string) $this->http()->withToken($this->signature())->post("/app/installations/{$installation}/access_tokens", [
            'repositories' => [substr($repository, strpos($repository, '/') + 1)],
            'permissions' => self::PERMISSIONS,
        ])->throw()->json('token');
    }

    /**
     * What GitHub's "register an app" page fills in by itself.
     *
     * @return array<string, mixed>
     */
    public function registration(string $root, string $return): array
    {
        // GitHub sends people back to the address they started from, so both names of this computer are allowed.
        $roots = [$root, str_replace('//localhost', '//127.0.0.1', $root), str_replace('//127.0.0.1', '//localhost', $root)];
        $path = route('github.callback', absolute: false);

        return [
            'name' => 'Milestone projects '.random_int(1000, 9999),
            'url' => $root,
            'description' => 'Shows a team’s commits beside its project milestones. Read-only.',
            'redirect_url' => $return,
            'callback_urls' => array_values(array_unique(array_map(fn ($base) => $base.$path, $roots))),
            'setup_url' => $root.route('github.installed', absolute: false),
            'setup_on_update' => true,
            // Teammates own repositories too, so people other than whoever registers it must be able to use it.
            'public' => true,
            'default_permissions' => self::PERMISSIONS,
        ];
    }

    /** @return array<string, mixed> the new app's id, slug, client_id, client_secret and pem */
    public function finishRegistration(string $code): array
    {
        // Without a body, Laravel sends [], which GitHub refuses.
        return $this->http()->withBody('{}', 'application/json')->post('/app-manifests/'.rawurlencode($code).'/conversions')->throw()->json();
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl('https://api.github.com')->acceptJson()->withUserAgent('Milestone')->timeout(15)->connectTimeout(5);
    }

    /** Proves to GitHub that this is Milestone: a short-lived JWT signed with its private key. */
    private function signature(): string
    {
        $encode = fn (string $data) => rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
        $now = time(); // GitHub checks this against the real time, so not now(), which follows the demo clock
        $unsigned = $encode('{"alg":"RS256","typ":"JWT"}').'.'.$encode(json_encode(['iat' => $now - 60, 'exp' => $now + 540, 'iss' => config('services.github.client_id')]));
        $key = openssl_pkey_get_private((string) base64_decode((string) config('services.github.private_key')));
        if (! $key || ! openssl_sign($unsigned, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('GITHUB_APP_PRIVATE_KEY can’t be read.');
        }

        return $unsigned.'.'.$encode($signature);
    }
}
