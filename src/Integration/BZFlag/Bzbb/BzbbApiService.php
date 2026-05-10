<?php

declare(strict_types=1);

namespace App\Integration\BZFlag\Bzbb;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * BZBB (abbreviation for BZFlag Bulletin Board) is an external service that we use to authenticate our users.
 */
final readonly class BzbbApiService
{
    // Configure these in your .env file in a real scenario
    private const string BZBB_LOGIN_URL = 'https://my.bzflag.org/weblogin.php';
    private const string BZBB_DB_URL = 'http://my.bzflag.org/db/';
    private const string BZBB_PROFILE_URL = 'https://forums.bzflag.org/memberlist.php';

    public function __construct(
        private HttpClientInterface $httpClient,
        private UrlGeneratorInterface $router,
        private LoggerInterface $logger,
    ) {
    }

    public function getProfileUrl(string $bzbbId): string
    {
        return self::BZBB_PROFILE_URL.'?mode=viewprofile&u='.urlencode($bzbbId);
    }

    public function getAuthorizationUrl(): string
    {
        // 1. Generate the absolute URL to your check route
        $callbackUrl = $this->router->generate('app_login_check', [], UrlGeneratorInterface::ABSOLUTE_URL);

        // 2. Append the placeholders required by BZBB.
        // IMPORTANT: These must be part of the URL that BZBB redirects *to*.
        $callbackUrlWithParams = $callbackUrl.'?token=%TOKEN%&username=%USERNAME%';

        // 3. Construct the final URL. The 'url' param must be encoded.
        $url = self::BZBB_LOGIN_URL.'?action=weblogin&url='.urlencode($callbackUrlWithParams);
        $this->logger->debug('Authorization URL: '.$url);

        return $url;
    }

    /**
     * Validates the token against the BZBB database.
     * Ported from legacy checkToken.php
     */
    public function validateToken(?string $token, ?string $username, string $serverIp, array $groupsToCheck): ?array
    {
        if (empty($token) || empty($username)) {
            return null;
        }

        $checkTokensParam = urlencode($username);

        // private IP addresses can *not* be validated via the API
        if (!IpUtils::isPrivateIp($serverIp)) {
            $checkTokensParam .= '@'.$serverIp;
        }

        $checkTokensParam .= '%3D'.$token;

        if ($groupsToCheck) {
            $checkTokensParam .= '&groups='.implode("%0D%0A", $groupsToCheck);
        }

        $url = self::BZBB_DB_URL.'?action=CHECKTOKENS&checktokens='.$checkTokensParam;
        try {
            $this->logger->debug('Validating login by BZBB', ['url' => $url]);
            $response = $this->httpClient->request('GET', $url);
            $content = $response->getContent();
        } catch (\Exception $e) {
            $this->logger->error('Error while fetching token from BZBB: '.$e->getMessage());

            return null;
        }

        // Parse response (legacy format)
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $content));

        $data = ['groups' => [], 'bzid' => null, 'username' => null];
        $isValid = false;

        foreach ($lines as $line) {
            if (str_starts_with($line, 'TOKGOOD: ')) {
                $isValid = true;
                // TOKGOOD: Username:GROUP1:GROUP2
                $parts = explode(':', substr($line, 9));
                // First part is username (skip), rest are groups
                if (count($parts) > 1) {
                    $data['groups'] = array_slice($parts, 1);
                }
            } elseif (str_starts_with($line, 'BZID: ')) {
                // BZID: 123456 Username
                $parts = explode(' ', substr($line, 6), 2);
                if (count($parts) >= 1) {
                    $data['bzid'] = $parts[0];
                    if (isset($parts[1])) {
                        $data['username'] = trim($parts[1]);
                    }
                }
            }
        }

        if ($isValid && !empty($data['bzid'])) {
            return $data;
        }

        return null;
    }
}
