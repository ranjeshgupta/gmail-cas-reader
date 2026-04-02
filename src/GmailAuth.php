<?php
namespace VRO;

use Google\Client;
use Google\Service\Gmail;

class GmailAuth
{
    private Client $client;
    private string $tokenFile;

    public function __construct()
    {
        $this->tokenFile = BASE_PATH . '/storage/token.json';
        @mkdir(dirname($this->tokenFile), 0755, true);

        $this->client = new Client();
        $this->client->setApplicationName('VRO CAS POC');
        $this->client->setScopes([Gmail::GMAIL_READONLY]);
        $this->client->setClientId($_ENV['GMAIL_CLIENT_ID'] ?? '');
        $this->client->setClientSecret($_ENV['GMAIL_CLIENT_SECRET'] ?? '');
        $this->client->setRedirectUri(rtrim($_ENV['APP_URL'] ?? '', '/') . '/oauth/callback.php');
        $this->client->setAccessType('offline');
        $this->client->setPrompt('select_account consent');
    }

    /** Returns ready-to-use Gmail service. Throws if not authenticated. */
    public function getService(): Gmail
    {
        $refreshToken = $_ENV['GMAIL_REFRESH_TOKEN'] ?? '';

        if ($refreshToken) {
            $this->client->refreshToken($refreshToken);
        } elseif (file_exists($this->tokenFile)) {
            $token = json_decode(file_get_contents($this->tokenFile), true);
            $this->client->setAccessToken($token);
            if ($this->client->isAccessTokenExpired() && isset($token['refresh_token'])) {
                $this->client->fetchAccessTokenWithRefreshToken($token['refresh_token']);
                file_put_contents($this->tokenFile, json_encode($this->client->getAccessToken()));
            }
        } else {
            throw new \RuntimeException('Not authenticated. Visit /oauth/setup.php first.');
        }

        return new Gmail($this->client);
    }

    public function getAuthUrl(): string
    {
        return $this->client->createAuthUrl();
    }

    public function exchangeCode(string $code): array
    {
        $token = $this->client->fetchAccessTokenWithAuthCode($code);
        if (isset($token['error'])) {
            throw new \RuntimeException($token['error_description'] ?? $token['error']);
        }
        file_put_contents($this->tokenFile, json_encode($token));
        return $token;
    }

    public function isAuthenticated(): bool
    {
        return !empty($_ENV['GMAIL_REFRESH_TOKEN']) || file_exists($this->tokenFile);
    }
}
