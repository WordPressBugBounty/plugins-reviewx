<?php

namespace ReviewX\Services;

\defined("ABSPATH") || exit;
use ReviewX\Api\AuthApi;
use ReviewX\Utilities\Helper;
use Throwable;
/**
 * Proves to the SaaS that this site is reachable from the public internet.
 *
 * ReviewX syncs by calling the site back, so an unreachable install can never
 * receive data. Before onboarding lets anyone connect, we mint a challenge, ask
 * the SaaS to fetch it from us, and keep the pass it returns.
 */
class ReachabilityService extends \ReviewX\Services\Service
{
    public const CHALLENGE_TRANSIENT = 'rvx_reachability_challenge';
    public const RESULT_TRANSIENT = 'rvx_reachability_result';
    public const PASS_OPTION = '_rvx_reachability_pass';
    /** How long a verdict is reused before we probe again. */
    private const RESULT_TTL = 900;
    /** How long the site will answer a given challenge. */
    private const CHALLENGE_TTL = 300;
    /**
     * Staging and local development builds ship a `.env.dev` file in the plugin
     * root. That already flips WPDrill's environment (Plugin.php) and already
     * points BaseApi at the dev API, so those installs are exempt here and the
     * dev API leaves enforcement off. Nothing extra to configure.
     */
    public function isExempt() : bool
    {
        if (\defined('REVIEWX_SKIP_REACHABILITY') && REVIEWX_SKIP_REACHABILITY) {
            return \true;
        }
        return \false;
    }
    /**
     * Ask the SaaS to verify this site. Cached, so revisiting onboarding does not
     * re-probe on every page load.
     *
     * @return array{reachable: bool, reason: string, message: string}
     */
    public function check(bool $force = \false) : array
    {
        if ($this->isExempt()) {
            return $this->result(\true, 'development', \__('Development build - site verification skipped.', 'reviewx'));
        }
        if (!$force) {
            $cached = \get_transient(self::RESULT_TRANSIENT);
            // A result (and its pass) is for one domain: after a domain change, check again.
            if (\is_array($cached) && ($cached['domain'] ?? '') === Helper::getWpDomainNameOnly()) {
                unset($cached['domain']);
                return $cached;
            }
        }
        $challenge = \wp_generate_password(40, \false);
        \set_transient(self::CHALLENGE_TRANSIENT, $challenge, self::CHALLENGE_TTL);
        try {
            $response = (new AuthApi())->reachability(['url' => \home_url(), 'domain' => Helper::getWpDomainNameOnly(), 'challenge' => $challenge]);
        } catch (Throwable $e) {
            \delete_transient(self::CHALLENGE_TRANSIENT);
            // Our own API is unreachable, which is not the site's fault. Do not
            // cache this or a blip locks the user out of onboarding.
            return $this->result(\false, 'saas_unreachable', \__('Could not contact ReviewX. Check your connection and try again.', 'reviewx'));
        }
        $body = $response->autoParse();
        $message = $body['message'] ?? '';
        $status = $response->getStatusCode();
        // The SaaS has not deployed the endpoint yet. During a staged rollout the
        // plugin can ship first, and a missing route must not read as "this site
        // is unreachable" — that would block onboarding for everyone.
        if ($status === 404) {
            \delete_transient(self::CHALLENGE_TRANSIENT);
            return $this->result(\true, 'not_supported', '');
        }
        if ($status !== 200) {
            \delete_option(self::PASS_OPTION);
            $result = $this->result(\false, $body['data']['reason'] ?? 'unreachable', $message);
            \set_transient(self::RESULT_TRANSIENT, $result + ['domain' => Helper::getWpDomainNameOnly()], self::RESULT_TTL);
            return $result;
        }
        \update_option(self::PASS_OPTION, $body['data']['pass'] ?? '', \true);
        $result = $this->result(\true, $body['data']['reason'] ?? 'verified', $message);
        \set_transient(self::RESULT_TRANSIENT, $result + ['domain' => Helper::getWpDomainNameOnly()], self::RESULT_TTL);
        return $result;
    }
    /**
     * Answer the SaaS probe. The challenge is the authentication here — the site
     * has no credentials yet, which is the whole point of the check.
     */
    public function matchesChallenge(string $challenge) : bool
    {
        $expected = \get_transient(self::CHALLENGE_TRANSIENT);
        if (!\is_string($expected) || $expected === '' || !\hash_equals($expected, $challenge)) {
            return \false;
        }
        \delete_transient(self::CHALLENGE_TRANSIENT);
        return \true;
    }
    public function getPass() : string
    {
        return (string) \get_option(self::PASS_OPTION, '');
    }
    public function forget() : void
    {
        \delete_option(self::PASS_OPTION);
        \delete_transient(self::RESULT_TRANSIENT);
        \delete_transient(self::CHALLENGE_TRANSIENT);
    }
    /**
     * @return array{reachable: bool, reason: string, message: string}
     */
    private function result(bool $reachable, string $reason, string $message) : array
    {
        return ['reachable' => $reachable, 'reason' => $reason, 'message' => $message];
    }
}
