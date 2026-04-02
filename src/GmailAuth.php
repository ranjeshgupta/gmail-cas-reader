<?php
namespace VRO;

use Google\Client;
use Google\Service\Gmail;

class GmailAuth
{
    private Client $client;
    private string $tokenFile;
    private string $account;

    public function __construct(string $account = '')
    {
        $this->account  = strtolower(trim($account));
        $tokensDir      = BASE_PATH . '/storage/tokens';
        @mkdir($tokensDir, 0755, true);

        if ($this->account) {
            $safe            = preg_replace('/[^a-z0-9._@-]/i', '_', $this->account);
            $this->tokenFile = $tokensDir . '/' . $safe . '.json';
        } else {
            $this->tokenFile = BASE_PATH . '/storage/token.json'; // legacy fallback
        }

        $this->client = new Client();
        $this->client->setApplicationName('VRO CAS POC');
        $this->client->setScopes([Gmail::GMAIL_READONLY]);
        $this->client->setClientId($_ENV['GMAIL_CLIENT_ID'] ?? '');
        $this->client->setClientSecret($_ENV['GMAIL_CLIENT_SECRET'] ?? '');
        $this->client->setRedirectUri(rtrim($_ENV['APP_URL'] ?? '', '/') . '/oauth/callback.php');
        $this->client->setAccessType('offline');
        $this->client->setPrompt('select_account consent');

        if ($this->account) {
            $this->client->setLoginHint($this->account);
        }
    }

    /** Returns ready-to-use Gmail service. Throws if not authenticated. */
    public function getService(): Gmail
    {
        if (!file_exists($this->tokenFile)) {
            throw new AuthException('Not authenticated. Complete OAuth first.');
        }

        $token = json_decode(file_get_contents($this->tokenFile), true);
        $this->client->setAccessToken($token);

        if ($this->client->isAccessTokenExpired()) {
            if (!isset($token['refresh_token'])) {
                throw new AuthException('Token expired. Re-authorize the account.');
            }
            $this->client->fetchAccessTokenWithRefreshToken($token['refresh_token']);
            file_put_contents($this->tokenFile, json_encode($this->client->getAccessToken()));
        }

        return new Gmail($this->client);
    }

    public function getAuthUrl(): string
    {
        return $this->client->createAuthUrl();
    }

    /**
     * Exchange auth code, detect the authorized email from Google profile,
     * save the token keyed by that email, and return the email address.
     */
    public function exchangeCode(string $code): string
    {
        $token = $this->client->fetchAccessTokenWithAuthCode($code);
        if (isset($token['error'])) {
            throw new \RuntimeException($token['error_description'] ?? $token['error']);
        }

        // Discover the actual authorized email from Google
        $this->client->setAccessToken($token);
        $gmail   = new Gmail($this->client);
        $profile = $gmail->users->getProfile('me');
        $email   = strtolower($profile->getEmailAddress());

        // Save token keyed by the actual email
        $tokensDir = BASE_PATH . '/storage/tokens';
        @mkdir($tokensDir, 0755, true);
        $safe = preg_replace('/[^a-z0-9._@-]/i', '_', $email);
        file_put_contents($tokensDir . '/' . $safe . '.json', json_encode($token));

        return $email;
    }

    public function isAuthenticated(): bool
    {
        return file_exists($this->tokenFile);
    }

    public function getAccount(): string
    {
        return $this->account;
    }
}
