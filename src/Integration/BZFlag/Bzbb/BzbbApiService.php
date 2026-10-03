<?php

declare(strict_types=1);

namespace App\Integration\BZFlag\Bzbb;

use Exception;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * BZBB (abbreviation for BZFlag Bulletin Board) is an external service that we use to authenticate our users.
 */
final readonly class BzbbApiService
{
    private const string BZBB_LOGIN_URL = 'https://my.bzflag.org/weblogin.php';
    private const string BZBB_DB_URL = 'https://my.bzflag.org/db/';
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
        $callbackUrl = $this->router->generate('app_login_check', [], UrlGeneratorInterface::ABSOLUTE_URL);

        // BZBB replaces these placeholders in the URL it redirects back to.
        $callbackUrlWithParams = $callbackUrl.'?token=%TOKEN%&username=%USERNAME%';

        $url = self::BZBB_LOGIN_URL.'?action=weblogin&url='.urlencode($callbackUrlWithParams);
        $this->logger->debug('Authorization URL: {url}', ['url' => $url]);

        return $url;
    }

    /**
     * Validates the token against the BZBB database.
     * Ported from legacy checkToken.php
     *
     * @param string|null $clientIp IP of the browser that obtained the token; BZBB
     *                              rejects the token if it was issued to another IP
     */
    public function validateToken(?string $token, ?string $username, ?string $clientIp, array $groupsToCheck): ?array
    {
        if (empty($token) || empty($username)) {
            return null;
        }

        $checkTokensParam = urlencode($username);

        // private IP addresses can *not* be validated via the API
        if ($clientIp !== null && !IpUtils::isPrivateIp($clientIp)) {
            $checkTokensParam .= '@'.$clientIp;
        }

        $checkTokensParam .= '%3D'.$token;

        if ($groupsToCheck) {
            $checkTokensParam .= '&groups='.implode("%0D%0A", $groupsToCheck);
        }

        $url = self::BZBB_DB_URL.'?action=CHECKTOKENS&checktokens='.$checkTokensParam;
        try {
            // Log without the URL: it contains the user's login token.
            $this->logger->debug('Validating login of {username} by BZBB', [
                'username' => $username,
                'clientIp' => $clientIp,
            ]);
            $response = $this->httpClient->request('GET', $url);
            $content = $response->getContent();
        } catch (Exception $e) {
            $this->logger->error('Error while fetching token from BZBB', ['exception' => $e]);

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
