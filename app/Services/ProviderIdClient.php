<?php

namespace App\Services;

use App\Exceptions\ProviderIdException;
use Closure;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Asks Health ID and Provider ID who somebody is (ADR 0008; the ministry's "คู่มือการเชื่อมต่อระบบ Provider ID ด้วย OAuth
 * ของ Health ID"). It answers with an identity only: the tokens are used here and dropped, never stored or logged.
 */
class ProviderIdClient
{
    public const LOGIN = 'login';

    public const TEST = 'test';

    private const PENDING = 'provider_id.pending';

    private const PENDING_SECONDS = 600;

    public function __construct(private ProviderIdSettings $settings) {}

    /** Sends the browser to Health ID, remembering in its session what the answer will be for. */
    public function redirect(Session $session, string $environment, string $purpose): RedirectResponse
    {
        $state = Str::random(40);
        $session->put(self::PENDING, ['state' => $state, 'environment' => $environment, 'purpose' => $purpose, 'at' => now()->timestamp]);
        $credentials = $this->settings->credentials($environment);

        return redirect()->away($this->url($environment, 'health').'/oauth/redirect?'.http_build_query([
            'client_id'     => $credentials['health_client_id'],
            'redirect_uri'  => $credentials['redirect_uri'],
            'response_type' => 'code',
            'state'         => $state,
        ]));
    }

    /**
     * What this browser asked for, when $state answers it. Takes it out of the session, so it works once.
     *
     * @return array{environment: string, purpose: string}|null
     */
    public function takePending(Session $session, mixed $state): ?array
    {
        $pending = $session->pull(self::PENDING);
        if (! is_array($pending) || ! is_string($state) || ! hash_equals($pending['state'], $state)
            || now()->timestamp - $pending['at'] > self::PENDING_SECONDS) {
            return null;
        }

        return ['environment' => $pending['environment'], 'purpose' => $pending['purpose']];
    }

    /**
     * @return string the SHA-256 of the person's 13-digit ID number. It can be turned back into the number by trying
     *                them all, so treat it like the number itself: do not store, log or show it.
     *
     * @throws ProviderIdException
     */
    public function identify(string $environment, #[\SensitiveParameter] string $code): string
    {
        $mine = $this->settings->credentials($environment);

        $healthToken = $this->ask(1, 'data.access_token', fn () => $this->http()->asForm()->post($this->url($environment, 'health').'/api/v1/token', [
            'grant_type'    => 'authorization_code',
            'code'          => $code,
            'redirect_uri'  => $mine['redirect_uri'],
            'client_id'     => $mine['health_client_id'],
            'client_secret' => $mine['health_client_secret'],
        ]));

        $providerToken = $this->ask(2, 'data.access_token', fn () => $this->http()->post($this->url($environment, 'provider').'/api/v1/services/token', [
            'client_id'  => $mine['provider_client_id'],
            'secret_key' => $mine['provider_secret_key'],
            'token_by'   => 'Health ID',
            'token'      => $healthToken,
        ]));

        return strtolower($this->ask(3, 'data.hash_cid', fn () => $this->http()->withToken($providerToken)->withHeaders([
            'client-id'  => $mine['provider_client_id'],
            'secret-key' => $mine['provider_secret_key'],
        ])->get($this->url($environment, 'provider').'/api/v1/services/profile')));
    }

    /** @param Closure(): Response $send */
    private function ask(int $step, string $wanted, Closure $send): string
    {
        try {
            $response = $send();
        } catch (ConnectionException) {
            throw new ProviderIdException($step, ProviderIdException::UNREACHABLE);
        }

        $message = is_string($response->json('message')) ? $response->json('message') : '';
        $thai = is_string($response->json('message_th')) ? $response->json('message_th') : '';
        $value = $response->json($wanted);
        if ($response->successful() && is_string($value) && $value !== '') {
            return $value;
        }

        throw new ProviderIdException($step, match (true) {
            $response->serverError() => ProviderIdException::UNREACHABLE,
            $step === 3 && $response->notFound(),
            $step > 1 && preg_match('/has (not|no) provider id/i', $message) === 1 => ProviderIdException::NO_PROVIDER,
            default => ProviderIdException::REJECTED,
        }, trim('HTTP '.$response->status().' '.Str::limit($thai !== '' ? $thai : $message, 150)));
    }

    private function http(): PendingRequest
    {
        return Http::withUserAgent('rdu-dashboard')->acceptJson()->connectTimeout(5)->timeout(15);
    }

    private function url(string $environment, string $service): string
    {
        return (string) config("rdu.provider_id.{$environment}.{$service}");
    }
}
