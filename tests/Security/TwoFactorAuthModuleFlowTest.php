<?php

declare(strict_types=1);

namespace {
    if (!function_exists('get_module_pref')) {
        function get_module_pref(string $name, ?string $module = null, ?int $user = null)
        {
            return $GLOBALS['twofactorauth_test_prefs'][$name] ?? 0;
        }
    }

    if (!function_exists('set_module_pref')) {
        function set_module_pref(string $name, mixed $value, ?string $module = null, ?int $user = null): void
        {
            $GLOBALS['twofactorauth_test_prefs'][$name] = $value;
            $GLOBALS['twofactorauth_test_pref_users'][$name] = $user;
        }
    }

    if (!function_exists('get_module_setting')) {
        function get_module_setting(string $name, ?string $module = null)
        {
            return $GLOBALS['twofactorauth_test_settings'][$name] ?? 0;
        }
    }

    require_once dirname(__DIR__, 2) . '/modules/twofactorauth.php';
}

namespace Lotgd\Tests\Security {

    use Lotgd\Doctrine\Bootstrap;
    use Lotgd\Nav;
    use Lotgd\Output;
    use Lotgd\Tests\Support\LegacyTwoFactorSecret;
    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\Attributes\PreserveGlobalState;
    use PHPUnit\Framework\Attributes\RunInSeparateProcess;
    use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
    use PHPUnit\Framework\TestCase;

    #[RunTestsInSeparateProcesses]
    #[PreserveGlobalState(false)]
    class TwoFactorAuthModuleFlowTest extends TestCase
    {
        protected function setUp(): void
        {
            global $session;

            Bootstrap::$conn = null;

            $session = [
                'loggedin' => true,
                'user' => [
                    'acctid' => 7,
                    'restorepage' => 'forest.php?op=fight',
                ],
                'allowednavs' => [
                    'forest.php?op=fight' => true,
                    'village.php' => true,
                ],
            ];

            $GLOBALS['twofactorauth_test_prefs'] = [
                'enabled' => 1,
                'pending_challenge' => 0,
                'resume_restorepage' => '',
                'resume_allowednavs_json' => '',
            ];

            $GLOBALS['twofactorauth_test_settings'] = [
                'token_digits' => 6,
                'period_seconds' => 30,
                'window' => 1,
                'max_attempts' => 5,
                'lock_seconds' => 120,
            ];
            $GLOBALS['twofactorauth_test_install_secret'] = 'test-install-secret-material';
            $_GET = [];
            $_POST = [];
            $GLOBALS['forms_output'] = '';
            unset($GLOBALS['twofactorauth_test_request_body']);
            $_SERVER['REQUEST_URI'] = 'runmodule.php?module=twofactorauth&op=challenge';
            $_SERVER['REQUEST_METHOD'] = 'POST';
        }

        protected function tearDown(): void
        {
            unset($GLOBALS['twofactorauth_test_install_secret'], $GLOBALS['twofactorauth_test_mail_transport']);

            parent::tearDown();
        }

        public function testLoginStagesSessionSnapshotAndEveryhitPersistsIt(): void
        {
            global $session;

            twofactorauth_dohook('player-login', []);

            self::assertTrue($session['twofactorauth_pending']);
            self::assertSame('forest.php?op=fight', $session['twofactorauth_resume_restorepage']);
            self::assertSame([
                'forest.php?op=fight' => true,
                'village.php' => true,
                'runmodule.php?module=twofactorauth&op=challenge' => true,
                'runmodule.php?module=twofactorauth&op=resume' => true,
                'runmodule.php?module=twofactorauth&op=setup' => true,
            ], $session['twofactorauth_resume_allowednavs']);
            self::assertSame('', $GLOBALS['twofactorauth_test_prefs']['resume_restorepage']);

            twofactorauth_dohook('everyhit', []);

            self::assertSame(1, $GLOBALS['twofactorauth_test_prefs']['pending_challenge']);
            self::assertSame('forest.php?op=fight', $GLOBALS['twofactorauth_test_prefs']['resume_restorepage']);
            self::assertArrayHasKey('pending_since', $GLOBALS['twofactorauth_test_prefs']);
            self::assertArrayNotHasKey('twofactorauth_resume_restorepage', $session);
            self::assertArrayNotHasKey('twofactorauth_resume_allowednavs', $session);

            $persistedNavs = json_decode((string) $GLOBALS['twofactorauth_test_prefs']['resume_allowednavs_json'], true);
            self::assertSame([
                'forest.php?op=fight' => true,
                'village.php' => true,
                'runmodule.php?module=twofactorauth&op=challenge' => true,
                'runmodule.php?module=twofactorauth&op=resume' => true,
                'runmodule.php?module=twofactorauth&op=setup' => true,
            ], $persistedNavs);
        }



        public function testLoginStagesSnapshotFromSerializedAccountAllowedNavsWhenSessionMapIsEmpty(): void
        {
            global $session;

            $session['allowednavs'] = [];
            $session['user']['allowednavs'] = serialize([
                'forest.php?op=fight' => true,
                'village.php' => true,
            ]);

            twofactorauth_dohook('player-login', []);

            self::assertSame(
                [
                    'forest.php?op=fight' => true,
                    'village.php' => true,
                    'runmodule.php?module=twofactorauth&op=challenge' => true,
                    'runmodule.php?module=twofactorauth&op=resume' => true,
                    'runmodule.php?module=twofactorauth&op=setup' => true,
                ],
                $session['twofactorauth_resume_allowednavs']
            );

            twofactorauth_dohook('everyhit', []);

            $persistedNavs = json_decode((string) $GLOBALS['twofactorauth_test_prefs']['resume_allowednavs_json'], true);
            self::assertSame([
                'forest.php?op=fight' => true,
                'village.php' => true,
                'runmodule.php?module=twofactorauth&op=challenge' => true,
                'runmodule.php?module=twofactorauth&op=resume' => true,
                'runmodule.php?module=twofactorauth&op=setup' => true,
            ], $persistedNavs);

            $resolvedTarget = twofactorauth_resolve_resume_target(
                (string) $GLOBALS['twofactorauth_test_prefs']['resume_restorepage'],
                twofactorauth_decode_allowednavs_snapshot((string) $GLOBALS['twofactorauth_test_prefs']['resume_allowednavs_json'])
            );

            self::assertSame('forest.php?op=fight', $resolvedTarget);
        }



        public function testPasskeyTransitionNavTargetsAreRegisteredInSnapshotHelper(): void
        {
            $snapshot = twofactorauth_ensure_nav_snapshot_has_passkey_transitions(['forest.php?op=fight' => true]);

            self::assertTrue((bool) ($snapshot['runmodule.php?module=twofactorauth&op=challenge'] ?? false));
            self::assertTrue((bool) ($snapshot['runmodule.php?module=twofactorauth&op=resume'] ?? false));
            self::assertTrue((bool) ($snapshot['runmodule.php?module=twofactorauth&op=setup'] ?? false));
        }

        public function testPersistedResumeSnapshotKeepsPasskeyTransitionTargetsAllowed(): void
        {
            global $session;

            $session['allowednavs'] = ['forest.php?op=fight' => true];

            twofactorauth_dohook('player-login', []);
            twofactorauth_dohook('everyhit', []);

            $persistedNavs = json_decode((string) $GLOBALS['twofactorauth_test_prefs']['resume_allowednavs_json'], true);
            self::assertIsArray($persistedNavs);
            self::assertTrue((bool) ($persistedNavs['runmodule.php?module=twofactorauth&op=challenge'] ?? false));
            self::assertTrue((bool) ($persistedNavs['runmodule.php?module=twofactorauth&op=resume'] ?? false));
            self::assertTrue((bool) ($persistedNavs['runmodule.php?module=twofactorauth&op=setup'] ?? false));
        }

        /**
         * Pending challenge must allow async transport calls to continue without redirect.
         *
         * Jaxon polling/passkey challenge methods expect JSON payloads from async/process.php;
         * forcing an HTML challenge redirect here would break the client-side JSON parser.
         */
        public function testEveryhitAllowsAsyncTransportWhileChallengeIsPending(): void
        {
            $GLOBALS['twofactorauth_test_prefs']['pending_challenge'] = 1;
            $_SERVER['REQUEST_URI'] = 'async/process.php';

            twofactorauth_dohook('everyhit', []);

            self::assertSame(1, $GLOBALS['twofactorauth_test_prefs']['pending_challenge']);
        }

        public function testVerifySuccessAddsResumeNavigation(): void
        {
            $secret = \TwoFactorAuthService::generateSecret();

            $GLOBALS['twofactorauth_test_prefs']['pending_challenge'] = 1;
            // Store a deterministic plain-encoded secret in tests so this flow assertion
            // does not depend on OpenSSL availability/behavior in the CI runtime.
            $storedSecret = $this->encodePlainStoredSecret($secret);
            $GLOBALS['twofactorauth_test_prefs']['secret_encrypted'] = $storedSecret;
            $GLOBALS['twofactorauth_test_prefs']['last_used_timestep'] = 0;
            $token = $this->currentTokenForStoredSecret($storedSecret);
            $_POST['token'] = $token;

            twofactorauth_handle_challenge_verification(Output::getInstance());

            self::assertSame(0, $GLOBALS['twofactorauth_test_prefs']['pending_challenge']);

            $foundResumeNav = false;
            foreach (Nav::getSections() as $section) {
                foreach ($section->getItems() as $item) {
                    if ($item->link === 'runmodule.php?module=twofactorauth&op=resume') {
                        $foundResumeNav = true;
                        break 2;
                    }
                }
            }

            self::assertTrue($foundResumeNav, 'Expected verify success to register resume navigation.');

            $this->assertSecurityLogContains('2FA token verification success');
        }

        public function testVerifyFailureKeepsChallengePendingForRetry(): void
        {
            $secret = \TwoFactorAuthService::generateSecret();
            $GLOBALS['twofactorauth_test_prefs']['pending_challenge'] = 1;
            // Use plain storage format for deterministic secret decryption in unit tests.
            $storedSecret = $this->encodePlainStoredSecret($secret);
            $GLOBALS['twofactorauth_test_prefs']['secret_encrypted'] = $storedSecret;
            $GLOBALS['twofactorauth_test_prefs']['failed_attempts'] = 0;
            $_POST['token'] = $this->differentTokenForStoredSecret($storedSecret);

            twofactorauth_handle_challenge_verification(Output::getInstance());

            self::assertSame(1, $GLOBALS['twofactorauth_test_prefs']['pending_challenge']);
            self::assertSame(1, $GLOBALS['twofactorauth_test_prefs']['failed_attempts']);
            self::assertSame(0, (int) ($GLOBALS['twofactorauth_test_prefs']['locked_until'] ?? 0));

            $this->assertSecurityLogContains('2FA token verification failure [diag=');
            $this->assertSecurityLogContains('reason=mismatch');
        }


        /**
         * The 2FA bootstrap path must persist secret-backed key material in the
         * main settings table using the longer identifier without truncation.
         */
        public function testSecretMaterialBootstrapPersistsLongMainSettingKey(): void
        {
            unset($GLOBALS['twofactorauth_test_install_secret']);

            $capturedSettingName = null;
            $capturedSettingValue = null;

            $settings = new class () extends \Lotgd\Settings {
                /** @var array<string, string> */
                private array $values = [];

                public function __construct()
                {
                }

                public function getSetting(string|int $settingname, mixed $default = false): mixed
                {
                    return $this->values[(string) $settingname] ?? $default;
                }

                public function saveSetting(string|int $settingname, mixed $value): bool
                {
                    $this->values[(string) $settingname] = (string) $value;
                    $GLOBALS['twofactorauth_saved_setting_name'] = (string) $settingname;
                    $GLOBALS['twofactorauth_saved_setting_value'] = (string) $value;

                    return true;
                }
            };

            $GLOBALS['settings'] = $settings;
            \Lotgd\Settings::setInstance($settings);

            $secretMaterial = twofactorauth_secret_material();
            $currentSigningKey = twofactorauth_current_signing_key();
            $capturedSettingName = $GLOBALS['twofactorauth_saved_setting_name'] ?? null;
            $capturedSettingValue = $GLOBALS['twofactorauth_saved_setting_value'] ?? null;

            self::assertSame('twofactorauth_key_material', $capturedSettingName);
            self::assertIsString($capturedSettingValue);
            self::assertSame($capturedSettingValue, $secretMaterial);
            self::assertSame(64, strlen($secretMaterial));
            self::assertSame(hash_hmac('sha256', 'lotgd|twofactorauth|v2', $secretMaterial), $currentSigningKey);
        }

        public function testVerifyAcceptsLegacyEncryptedSecretAndReencryptsWithCurrentKey(): void
        {
            // Pre-existing, and latent because CI always has openssl: without
            // it the stored format is `plain:`, the legacy blob is byte-equal
            // to the re-encrypted one, and the assertion below that they differ
            // fails for a reason that is not about the legacy key. Found while
            // guarding the two new fixtures beside it.
            self::requireCbcStorage();

            $secret = \TwoFactorAuthService::generateSecret();
            $legacyStoredSecret = \TwoFactorAuthService::encryptSecret($secret, twofactorauth_legacy_signing_key());

            $GLOBALS['twofactorauth_test_prefs']['pending_challenge'] = 1;
            $GLOBALS['twofactorauth_test_prefs']['secret_encrypted'] = $legacyStoredSecret;
            $GLOBALS['twofactorauth_test_prefs']['last_used_timestep'] = 0;
            $_POST['token'] = \TwoFactorAuthService::generateTokenAtTime($secret, 6, 30, time());

            twofactorauth_handle_challenge_verification(Output::getInstance());

            self::assertSame(
                0,
                $GLOBALS['twofactorauth_test_prefs']['pending_challenge'],
                'the challenge was not cleared, so verification refused the token' . $this->verificationDiagnostics()
            );
            self::assertNotSame($legacyStoredSecret, $GLOBALS['twofactorauth_test_prefs']['secret_encrypted']);
            self::assertSame(
                $secret,
                \TwoFactorAuthService::decryptSecret(
                    (string) $GLOBALS['twofactorauth_test_prefs']['secret_encrypted'],
                    twofactorauth_current_signing_key()
                )
            );
        }

        /**
         * The legacy key is still tried when the current key answers with
         * garbage.
         *
         * This is the defect behind the CI failure of the test directly above,
         * which #1545 chased over 240 isolated runs and eight orderings without
         * reproducing. It is not a test problem. `encryptSecret()` stores
         * aes-256-cbc with no authentication tag, so `decryptSecret()` under the
         * wrong key fails only on invalid PKCS#7 padding -- about 255 times in
         * 256 -- and `twofactorauth_decrypt_secret_with_compat()` accepted
         * anything that was not the empty string. One legacy blob in 262
         * therefore "decrypted" under the current key into 47 random bytes, and
         * the legacy key was never tried.
         *
         * For a player that is not a flake, because the blob and both keys are
         * fixed for their account: every correct token refused as a mismatch,
         * `failed_attempts` climbing toward the lockout, and nothing they can do
         * about it.
         *
         * The colliding blob is searched for rather than hard-coded. A constant
         * would be tied to whatever keys this harness happens to derive, and
         * would quietly stop exercising anything the day one of them changed.
         *
         * The fixture is built by LegacyTwoFactorSecret rather than by
         * encryptSecret(), which now writes the authenticated format and can no
         * longer produce the thing this test is about. That is the change
         * working: a wrong key cannot decrypt an `enc2:` blob at all, so the
         * search would have run out and this test would have quietly measured
         * nothing. What it still measures is the format that is on disk.
         */
        public function testALegacySecretIsReadEvenWhenTheCurrentKeyDecryptsItToGarbage(): void
        {
            self::requireCbcStorage();

            $current = twofactorauth_current_signing_key();
            $legacy = twofactorauth_legacy_signing_key();

            self::assertNotSame($current, $legacy, 'precondition: there are two distinct keys to choose between');

            $collision = LegacyTwoFactorSecret::findWrongKeyCollision($legacy, $current);

            self::assertNotNull(
                $collision,
                'no legacy blob in 20000 decrypted under the current key, so this test exercised nothing'
            );

            $secret = $collision['secret'];
            $blob = $collision['blob'];

            $state = twofactorauth_decrypt_secret_with_compat($blob);

            self::assertSame(
                $secret,
                $state['secret'],
                'the compatibility read returned the current key\'s garbage instead of the secret'
            );
            self::assertTrue($state['used_legacy'], 'and it must know it read with the legacy key');
            self::assertTrue($state['needs_reencrypt'], 'so that the next success re-encrypts it forward');
        }

        /**
         * The migration itself: an account stored in the weak format moves to
         * the strong one the next time its owner verifies.
         *
         * This is the whole delivery mechanism. There is no sweep and no schema
         * change -- the secret lives in a module pref, and the only moment the
         * game has both the plaintext and a reason to write is a successful
         * verification. So if this does not happen, nothing migrates ever, and
         * the new format protects only accounts created after the release.
         *
         * Asserted on the prefix rather than on "it changed", because a
         * re-encryption that wrote `enc:` again would also change the bytes --
         * the iv is random -- and would look exactly like success.
         */
        public function testASuccessfulVerificationRewritesALegacyBlobInTheAuthenticatedFormat(): void
        {
            self::requireCbcStorage();

            if (!\TwoFactorAuthService::supportsAuthenticatedStorage()) {
                self::markTestSkipped('this build cannot write aes-256-gcm, so there is nothing to migrate to');
            }

            $secret = \TwoFactorAuthService::generateSecret();
            $legacyBlob = LegacyTwoFactorSecret::encrypt($secret, twofactorauth_current_signing_key());

            self::assertStringStartsWith('enc:', $legacyBlob, 'precondition: the account starts in the weak format');

            $GLOBALS['twofactorauth_test_prefs']['pending_challenge'] = 1;
            $GLOBALS['twofactorauth_test_prefs']['secret_encrypted'] = $legacyBlob;
            $GLOBALS['twofactorauth_test_prefs']['last_used_timestep'] = 0;
            $_POST['token'] = \TwoFactorAuthService::generateTokenAtTime($secret, 6, 30, time());

            twofactorauth_handle_challenge_verification(Output::getInstance());

            self::assertSame(
                0,
                $GLOBALS['twofactorauth_test_prefs']['pending_challenge'],
                'the challenge was not cleared, so verification refused the token' . $this->verificationDiagnostics()
            );

            $stored = (string) $GLOBALS['twofactorauth_test_prefs']['secret_encrypted'];

            self::assertStringStartsWith(
                'enc2:',
                $stored,
                'a successful verification left the account in the unauthenticated format'
            );
            self::assertSame(
                $secret,
                \TwoFactorAuthService::decryptSecret($stored, twofactorauth_current_signing_key()),
                'and the rewritten blob must still be the same secret'
            );
        }

        /**
         * The ordinary case is unchanged: a blob written with the current key is
         * read with the current key, and is not reported as legacy.
         *
         * Here because the check added above is a `continue`, and a `continue`
         * placed one condition too wide would send every read down the legacy
         * branch while the test before this one stayed green.
         */
        public function testACurrentKeySecretIsStillReadWithoutTheLegacyFallback(): void
        {
            $secret = \TwoFactorAuthService::generateSecret();
            $blob = \TwoFactorAuthService::encryptSecret($secret, twofactorauth_current_signing_key());

            $state = twofactorauth_decrypt_secret_with_compat($blob);

            self::assertSame($secret, $state['secret']);
            self::assertFalse($state['used_legacy']);
            self::assertFalse($state['needs_reencrypt'], 'it is already in the current format');
        }

        public function testDisableConfirmationAcceptsLegacySignedToken(): void
        {
            global $session;

            $legacyToken = \TwoFactorAuthService::signDisableToken(
                7,
                'player@example.test',
                time() + 300,
                twofactorauth_legacy_signing_key()
            );

            $session['user']['emailaddress'] = 'player@example.test';
            $_GET['token'] = $legacyToken;
            $GLOBALS['twofactorauth_test_prefs']['enabled'] = 1;
            $GLOBALS['twofactorauth_test_prefs']['secret_encrypted'] = $this->encodePlainStoredSecret(\TwoFactorAuthService::generateSecret());
            $GLOBALS['twofactorauth_test_prefs']['disable_token_hash'] = hash('sha256', $legacyToken);
            $GLOBALS['twofactorauth_test_prefs']['disable_token_expires'] = time() + 300;

            twofactorauth_handle_disable_confirmation(Output::getInstance());

            self::assertSame(0, $GLOBALS['twofactorauth_test_prefs']['enabled']);
            self::assertSame('', $GLOBALS['twofactorauth_test_prefs']['secret_encrypted']);
            self::assertSame('', $GLOBALS['twofactorauth_test_prefs']['disable_token_hash']);
        }

        public function testVerifyLockoutStillAppliesAfterThreshold(): void
        {
            $secret = \TwoFactorAuthService::generateSecret();
            $GLOBALS['twofactorauth_test_prefs']['pending_challenge'] = 1;
            // Use plain storage format for deterministic secret decryption in unit tests.
            $storedSecret = $this->encodePlainStoredSecret($secret);
            $GLOBALS['twofactorauth_test_prefs']['secret_encrypted'] = $storedSecret;
            $GLOBALS['twofactorauth_test_prefs']['failed_attempts'] = 4;
            $_POST['token'] = $this->differentTokenForStoredSecret($storedSecret);

            twofactorauth_handle_challenge_verification(Output::getInstance());

            self::assertSame(5, $GLOBALS['twofactorauth_test_prefs']['failed_attempts']);
            self::assertGreaterThan(time(), (int) $GLOBALS['twofactorauth_test_prefs']['locked_until']);

            $this->assertSecurityLogContains('2FA token verification failure [diag=');
            $this->assertSecurityLogContains('reason=locked');
        }

        public function testBeginPasskeyAuthReadsPendingStateFromModulePrefsOnSynchronousRoute(): void
        {
            global $session;

            // Module prefs are the canonical persisted 2FA challenge state for
            // synchronous passkey routes; nested session data is intentionally
            // not seeded here so this regression covers the persisted-path read.
            $GLOBALS['twofactorauth_test_prefs']['pending_challenge'] = 1;
            $GLOBALS['twofactorauth_test_prefs']['locked_until'] = 0;
            $session['twofactorauth_csrf'] = 'csrf-test-token';
            $_POST['csrf_token'] = 'wrong-token';
            $GLOBALS['forms_output'] = '';

            twofactorauth_handle_begin_passkey_auth();

            $payload = json_decode((string) $GLOBALS['forms_output'], true);
            self::assertSame([
                'ok' => false,
                'error' => 'csrf',
                'code' => 'csrf',
            ], $payload);
        }

        public function testVerifyPasskeyRejectsEmptyCsrfOnSynchronousRoute(): void
        {
            global $session;

            $GLOBALS['twofactorauth_test_prefs']['pending_challenge'] = 1;
            $GLOBALS['twofactorauth_test_prefs']['failed_attempts'] = 0;
            $session['twofactorauth_csrf'] = 'csrf-test-token';
            $GLOBALS['twofactorauth_test_request_body'] = json_encode([
                'id' => 'credential-id',
                'response' => [],
            ]);
            $GLOBALS['forms_output'] = '';

            twofactorauth_handle_passkey_verification();

            $payload = json_decode((string) $GLOBALS['forms_output'], true);
            self::assertSame([
                'ok' => false,
                'error' => 'csrf',
                'code' => 'csrf',
            ], $payload);
            self::assertSame(0, $GLOBALS['twofactorauth_test_prefs']['failed_attempts']);
        }

        #[RunInSeparateProcess]
        public function testResumeRestoresSnapshotAndResolvesTarget(): void
        {
            global $session;

            $session['user']['restorepage'] = '';
            $session['allowednavs'] = [];

            $GLOBALS['twofactorauth_test_prefs']['pending_challenge'] = 0;
            $GLOBALS['twofactorauth_test_prefs']['resume_restorepage'] = 'forest.php?op=fight';
            $GLOBALS['twofactorauth_test_prefs']['resume_allowednavs_json'] = json_encode(['forest.php?op=fight' => true]);

            $storedTarget = trim((string) get_module_pref('resume_restorepage'));
            $storedAllowedNavs = twofactorauth_decode_allowednavs_snapshot((string) get_module_pref('resume_allowednavs_json'));

            $session['allowednavs'] = $storedAllowedNavs;
            $session['user']['restorepage'] = $storedTarget;
            $resolvedTarget = twofactorauth_resolve_resume_target($storedTarget, $storedAllowedNavs);
            twofactorauth_clear_resume_snapshot();
            twofactorauth_clear_session_staging_keys();

            self::assertSame('forest.php?op=fight', $resolvedTarget);
            self::assertSame('forest.php?op=fight', $session['user']['restorepage']);
            self::assertSame(['forest.php?op=fight' => true], $session['allowednavs']);
            self::assertSame('', $GLOBALS['twofactorauth_test_prefs']['resume_restorepage']);
            self::assertSame('', $GLOBALS['twofactorauth_test_prefs']['resume_allowednavs_json']);
        }

        /**
         * The challenge's own steps skip the allowed-nav check while a login is
         * between password and resume: any other request the browser makes in
         * that time replaces the stored links.
         */
        #[DataProvider('challengeRequests')]
        public function testOnlyAnOpenChallengeSkipsForcedNavigation(
            string $module,
            string $op,
            int $pending,
            string $snapshot,
            bool $expected
        ): void {
            $GLOBALS['twofactorauth_test_prefs']['pending_challenge'] = $pending;
            $GLOBALS['twofactorauth_test_prefs']['resume_allowednavs_json'] = $snapshot;
            $_GET = ['module' => $module, 'op' => $op];

            twofactorauth_note_challenge_request();

            self::assertSame($expected, twofactorauth_getmoduleinfo()['override_forced_nav']);
        }

        /**
         * @return array<string, array{string, string, int, string, bool}>
         */
        public static function challengeRequests(): array
        {
            $snapshot = '{"forest.php?op=fight":true}';

            return [
                'token while pending' => ['twofactorauth', 'verify', 1, $snapshot, true],
                'resume after a passkey' => ['twofactorauth', 'resume', 0, $snapshot, true],
                'challenge reloaded after success' => ['twofactorauth', 'challenge', 0, $snapshot, true],
                'resume a second time' => ['twofactorauth', 'resume', 0, '', false],
                'challenge without a login' => ['twofactorauth', 'challenge', 0, '', false],
                'setup while pending' => ['twofactorauth', 'setup', 1, $snapshot, false],
                'recovery link while pending' => ['twofactorauth', 'confirm_disable', 1, $snapshot, true],
                'recovery link without a login' => ['twofactorauth', 'confirm_disable', 0, '', false],
                'recovery mail while pending' => ['twofactorauth', 'disable_email', 1, $snapshot, false],
                'another module while pending' => ['cities', 'verify', 1, $snapshot, false],
            ];
        }

        /**
         * The whole recovery: the mailed address is absolute, passes the
         * challenge's lock in a later login, and turns every factor off.
         */
        public function testTheMailedRecoveryLinkTurnsTwoFactorOff(): void
        {
            global $session;

            $mails = [];
            $GLOBALS['twofactorauth_test_mail_transport'] = static function (array $to, string $body) use (&$mails): bool {
                $mails[] = [$to, $body];

                return true;
            };
            \Lotgd\Settings::setInstance(new \Lotgd\Tests\Stubs\DummySettings([
                'serverurl' => 'https://game.example/',
                'gameadminemail' => 'admin@game.example',
            ]));
            $GLOBALS['settings'] = \Lotgd\Settings::getInstance();
            $session['user']['login'] = 'player';
            $session['user']['emailaddress'] = 'player@example.test';
            $GLOBALS['twofactorauth_test_settings']['disable_link_ttl_minutes'] = 15;
            $GLOBALS['twofactorauth_test_prefs']['pending_challenge'] = 1;

            twofactorauth_handle_disable_via_email(Output::getInstance());
            // A second request right away sends nothing.
            twofactorauth_handle_disable_via_email(Output::getInstance());

            self::assertCount(1, $mails);
            self::assertSame(['player@example.test' => 'player'], $mails[0][0]);
            self::assertSame(1, preg_match('~https://game\.example/(runmodule\.php\S+)~', $mails[0][1], $match));

            // The player logs out and in again before opening the link.
            twofactorauth_dohook('player-logout', []);
            $GLOBALS['twofactorauth_test_prefs']['pending_challenge'] = 1;
            $_SERVER['REQUEST_URI'] = '/' . $match[1];
            parse_str((string) parse_url($match[1], PHP_URL_QUERY), $_GET);

            twofactorauth_dohook('everyhit', []);
            self::assertTrue(twofactorauth_getmoduleinfo()['override_forced_nav']);

            $GLOBALS['twofactorauth_test_prefs']['passkeys_enabled'] = 1;
            twofactorauth_handle_disable_confirmation(Output::getInstance());

            self::assertSame(0, $GLOBALS['twofactorauth_test_prefs']['enabled']);
            self::assertSame(0, $GLOBALS['twofactorauth_test_prefs']['passkeys_enabled']);
            self::assertSame(0, $GLOBALS['twofactorauth_test_prefs']['pending_challenge']);
            $deletes = array_filter(
                \Lotgd\MySQL\Database::getDoctrineConnection()->executeStatements,
                static fn (array $statement): bool => str_starts_with($statement['sql'], 'DELETE FROM')
                    && str_contains($statement['sql'], 'twofactorauth_passkeys')
            );
            self::assertNotEmpty($deletes);
        }

        public function testAForgedRecoveryLinkChangesNothing(): void
        {
            global $session;

            $session['user']['emailaddress'] = 'player@example.test';
            $GLOBALS['twofactorauth_test_prefs']['pending_challenge'] = 1;
            $_GET = ['module' => 'twofactorauth', 'op' => 'confirm_disable', 'token' => 'forged.token'];

            twofactorauth_handle_disable_confirmation(Output::getInstance());

            self::assertSame(1, $GLOBALS['twofactorauth_test_prefs']['enabled']);
            self::assertSame(1, $GLOBALS['twofactorauth_test_prefs']['pending_challenge']);
        }

        /**
         * Before the login is complete, a preference set without an account id
         * stays in memory: what an earlier login left would come back.
         */
        public function testALoginWithoutTwoFactorClearsTheStoredStateInTheDatabase(): void
        {
            $GLOBALS['twofactorauth_test_prefs']['enabled'] = 0;
            // No passkey either: the stub answers unknown queries with a row.
            \Lotgd\MySQL\Database::getDoctrineConnection()->queryResultsByPattern['/credential_id_hash/'] = [];
            $GLOBALS['twofactorauth_test_prefs']['pending_challenge'] = 1;
            $GLOBALS['twofactorauth_test_prefs']['resume_allowednavs_json'] = '{"forest.php?op=fight":true}';

            twofactorauth_dohook('player-login', []);

            foreach (['passkeys_enabled', 'pending_challenge', 'resume_restorepage', 'resume_allowednavs_json'] as $pref) {
                self::assertSame(7, $GLOBALS['twofactorauth_test_pref_users'][$pref] ?? null, $pref);
            }
            self::assertFalse(twofactorauth_has_resume_snapshot());
            self::assertSame(0, $GLOBALS['twofactorauth_test_prefs']['pending_challenge']);
        }

        public function testAPasskeyOnlyAccountCannotPassWithAToken(): void
        {
            $GLOBALS['twofactorauth_test_prefs']['enabled'] = 0;
            $GLOBALS['twofactorauth_test_prefs']['pending_challenge'] = 1;
            $GLOBALS['twofactorauth_test_prefs']['secret_encrypted'] = '';
            $_POST['token'] = '000000';

            twofactorauth_handle_challenge_verification(Output::getInstance());

            self::assertSame(1, $GLOBALS['twofactorauth_test_prefs']['pending_challenge']);
            self::assertSame(1, $GLOBALS['twofactorauth_test_prefs']['failed_attempts']);
        }

        public function testLogoutAndANewLoginKeepTheLockout(): void
        {
            global $session;

            $lockedUntil = time() + 60;
            $GLOBALS['twofactorauth_test_prefs']['pending_challenge'] = 1;
            $GLOBALS['twofactorauth_test_prefs']['failed_attempts'] = 5;
            $GLOBALS['twofactorauth_test_prefs']['locked_until'] = $lockedUntil;

            twofactorauth_dohook('player-logout', []);
            self::assertSame(0, $GLOBALS['twofactorauth_test_prefs']['pending_challenge']);

            $session['twofactorauth_pending'] = true;
            twofactorauth_dohook('everyhit', []);

            self::assertSame(1, $GLOBALS['twofactorauth_test_prefs']['pending_challenge']);
            self::assertSame(5, $GLOBALS['twofactorauth_test_prefs']['failed_attempts']);
            self::assertSame($lockedUntil, $GLOBALS['twofactorauth_test_prefs']['locked_until']);
        }

        public function testLogoutForgetsThePageToReturnTo(): void
        {
            $GLOBALS['twofactorauth_test_prefs']['resume_restorepage'] = 'forest.php?op=fight';
            $GLOBALS['twofactorauth_test_prefs']['resume_allowednavs_json'] = '{"forest.php?op=fight":true}';

            twofactorauth_dohook('player-logout', []);

            self::assertFalse(twofactorauth_has_resume_snapshot());
            self::assertSame('', $GLOBALS['twofactorauth_test_prefs']['resume_restorepage']);
        }

        /**
         * Assert that a verification outcome reached the security channel.
         *
         * These outcomes used to be written to the per-character debug log, which
         * is a record of what a player earned and spent. An authentication result
         * belongs in the game log's security category instead, where an operator
         * reviews them.
         */
        private function assertSecurityLogContains(string $expectedMessage): void
        {
            $matches = array_filter(
                Bootstrap::$conn?->executeStatements ?? [],
                static function (array $statement) use ($expectedMessage): bool {
                    if (!str_contains((string) ($statement['sql'] ?? ''), 'gamelog')) {
                        return false;
                    }

                    if (($statement['params']['category'] ?? '') !== 'security') {
                        return false;
                    }

                    return str_contains((string) ($statement['params']['message'] ?? ''), $expectedMessage);
                }
            );

            self::assertNotEmpty($matches, sprintf('Expected security log message not found: %s', $expectedMessage));
        }

        /**
         * Everything the verification handler recorded about why it refused.
         *
         * For failure messages, not for assertions. This test file has gone red
         * twice in CI and never locally, and the message was "1 is identical
         * to 0" -- which fits a wrong token, a stale timestep, a lockout and a
         * decryption failure equally well. Four candidate causes were measured
         * and all four ruled out, which is exactly the work a failure message
         * should have made unnecessary.
         *
         * The handler already logs its reason (`reason=mismatch` and friends);
         * nothing needed inventing, only reading.
         */
        private function verificationDiagnostics(): string
        {
            // setUp() sets Bootstrap::$conn to null, so a failure before a
            // connection exists must not be reported as "the handler logged
            // nothing" -- that is a claim about the handler, when the truth is
            // that this could not look. A message that overstates what it
            // checked is the fault this whole change is about.
            $connection = Bootstrap::$conn;
            $statements = $connection?->executeStatements;

            if ($statements === null) {
                $log = '(no database connection, so nothing could be read)';
            } else {
                $reasons = [];
                foreach ($statements as $statement) {
                    if (!str_contains((string) ($statement['sql'] ?? ''), 'gamelog')) {
                        continue;
                    }

                    if (($statement['params']['category'] ?? '') !== 'security') {
                        continue;
                    }

                    $reasons[] = (string) ($statement['params']['message'] ?? '');
                }

                $log = $reasons === [] ? '(nothing logged)' : implode(' | ', $reasons);
            }

            $prefs = $GLOBALS['twofactorauth_test_prefs'] ?? [];

            // One reading of the clock, not two: a diagnosis whose job includes
            // answering time questions must not report a `now` and a timestep
            // that disagree because a second ticked between them.
            $now = time();

            return sprintf(
                "\nsecurity log: %s\nfailed_attempts=%s locked_until=%s (now=%d) last_used_timestep=%s"
                    . "\ntoken=%s current step=%d",
                $log,
                var_export($prefs['failed_attempts'] ?? null, true),
                var_export($prefs['locked_until'] ?? null, true),
                $now,
                var_export($prefs['last_used_timestep'] ?? null, true),
                var_export($_POST['token'] ?? null, true),
                intdiv($now, 30)
            );
        }

        /**
         * Encode a TOTP secret using the legacy plain-at-rest format.
         *
         * Tests that exercise challenge-control flow should not depend on OpenSSL internals.
         */
        private function encodePlainStoredSecret(string $secret): string
        {
            $encoded = rtrim(strtr(base64_encode($secret), '+/', '-_'), '=');

            return 'plain:' . $encoded;
        }

        /**
         * A fixture about the legacy key needs a format that has keys.
         *
         * encryptSecret() falls back to `plain:` when openssl is unavailable,
         * and that format does not consult the key at all -- so every key
         * "works", there is no fallback to exercise and nothing to re-encrypt.
         * Measured with both functions disabled: the tests that call this fail,
         * for that reason rather than the one they are about.
         * Reported by Codex.
         */
        private static function requireCbcStorage(): void
        {
            if (!function_exists('openssl_encrypt') || !function_exists('openssl_decrypt')) {
                self::markTestSkipped('without openssl the stored format is `plain:`, which ignores the key');
            }
        }

        /**
         * Build a token that should currently validate for a given at-rest secret string.
         */
        private function currentTokenForStoredSecret(string $storedSecret): string
        {
            $secret = \TwoFactorAuthService::decryptSecret($storedSecret, twofactorauth_signing_key());

            return \TwoFactorAuthService::generateTokenAtTime($secret, 6, 30, time());
        }

        /**
         * Build a token that intentionally differs from the current valid token.
         */
        private function differentTokenForStoredSecret(string $storedSecret): string
        {
            $current = (int) $this->currentTokenForStoredSecret($storedSecret);
            $next = ($current + 1) % 1000000;

            return str_pad((string) $next, 6, '0', STR_PAD_LEFT);
        }
    }
}
