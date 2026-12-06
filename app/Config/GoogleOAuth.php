<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class GoogleOAuth extends BaseConfig
{
    public string $clientId = '';
    public string $clientSecret = '';
    public string $redirectUri = '';
    public string $scopes = 'openid email profile';
    public string $prompt = 'select_account';
    public string $hostedDomain = '';
    public int $httpTimeout = 15;

    public string $authEndpoint = 'https://accounts.google.com/o/oauth2/v2/auth';
    public string $tokenEndpoint = 'https://oauth2.googleapis.com/token';
    public string $userInfoEndpoint = 'https://openidconnect.googleapis.com/v1/userinfo';

    public function __construct()
    {
        parent::__construct();

        $envClientId = env('GOOGLE_CLIENT_ID');
        if (is_string($envClientId) && trim($envClientId) !== '') {
            $this->clientId = trim($envClientId);
        } else {
            $this->clientId = trim($this->clientId);
        }

        $envClientSecret = env('GOOGLE_CLIENT_SECRET');
        if (is_string($envClientSecret) && trim($envClientSecret) !== '') {
            $this->clientSecret = trim($envClientSecret);
        } else {
            $this->clientSecret = trim($this->clientSecret);
        }

        $envRedirectUri = env('GOOGLE_REDIRECT_URI');
        if (is_string($envRedirectUri) && trim($envRedirectUri) !== '') {
            $this->redirectUri = trim($envRedirectUri);
        } else {
            $this->redirectUri = trim($this->redirectUri);
        }

        $envHostedDomain = env('GOOGLE_HOSTED_DOMAIN');
        if (is_string($envHostedDomain) && trim($envHostedDomain) !== '') {
            $this->hostedDomain = trim($envHostedDomain);
        } else {
            $this->hostedDomain = trim($this->hostedDomain);
        }
    }

    public function getRedirectUri(): string
    {
        $configuredUri = rtrim(trim($this->redirectUri), '/');
        $isHttps       = $this->isHttpsRequest();
        $requestHost   = $this->getCurrentRequestHost($isHttps);

        $uri = $configuredUri;

        if (
            $uri === ''
            || ($requestHost !== '' && $this->isLocalhostUri($uri) && !$this->uriMatchesHost($uri, $requestHost, $isHttps))
        ) {
            $uri = $this->buildDynamicRedirectUri($requestHost, $isHttps);
        }

        if ($isHttps && str_starts_with(strtolower($uri), 'http://') && !$this->isLocalhostUri($uri)) {
            $uri = 'https://' . substr($uri, 7);
        }

        return $this->normalizeRedirectUri($uri);
    }

    public function isConfigured(): bool
    {
        return $this->clientId !== '' && $this->clientSecret !== '';
    }

    protected function isHttpsRequest(): bool
    {
        $forwardedProto = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));

        return (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
            || strtolower((string) ($_SERVER['REQUEST_SCHEME'] ?? '')) === 'https'
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on'
            || str_starts_with($forwardedProto, 'https')
            || str_contains(strtolower((string) ($_SERVER['HTTP_CF_VISITOR'] ?? '')), '"scheme":"https"');
    }

    protected function getCurrentRequestHost(bool $isHttps): string
    {
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '' || preg_match('/^[a-z0-9.-]+(?::\d{1,5})?$/i', $host) !== 1) {
            return '';
        }

        $host = strtolower($host);

        return preg_replace($isHttps ? '/:443$/' : '/:80$/', '', $host) ?? $host;
    }

    protected function isLocalhostUri(string $uri): bool
    {
        return preg_match('#^https?://(localhost|127\.0\.0\.1)(:|/|$)#i', $uri) === 1;
    }

    protected function uriMatchesHost(string $uri, string $requestHost, bool $isHttps): bool
    {
        $parts = parse_url($uri);
        if (!is_array($parts) || empty($parts['host'])) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ($isHttps ? 'https' : 'http')));
        $host   = strtolower((string) $parts['host']);
        $port   = isset($parts['port']) ? (int) $parts['port'] : null;

        if (($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80)) {
            $port = null;
        }

        $uriHost = $host . ($port !== null ? ':' . $port : '');

        return $uriHost === $requestHost;
    }

    protected function buildDynamicRedirectUri(string $requestHost, bool $isHttps): string
    {
        $baseCallback = rtrim(base_url('auth/google/callback'), '/');

        if ($requestHost === '' || $this->uriMatchesHost($baseCallback, $requestHost, $isHttps)) {
            return $baseCallback;
        }

        $scheme = $isHttps ? 'https' : 'http';

        return "{$scheme}://{$requestHost}/auth/google/callback";
    }

    protected function normalizeRedirectUri(string $uri): string
    {
        $uri = rtrim(trim($uri), '/');

        if (str_starts_with(strtolower($uri), 'https://')) {
            return preg_replace('#^(https://[^/:]+):443(/|$)#i', '$1$2', $uri) ?? $uri;
        }

        if (str_starts_with(strtolower($uri), 'http://')) {
            return preg_replace('#^(http://[^/:]+):80(/|$)#i', '$1$2', $uri) ?? $uri;
        }

        return $uri;
    }
}
