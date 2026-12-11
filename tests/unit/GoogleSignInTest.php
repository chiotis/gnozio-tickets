<?php

declare(strict_types=1);

use App\Controllers\Public\AuthController;
use App\Core\Auth;
use App\Models\Setting;
use App\Models\User;
use App\Services\Auth\GoogleOAuth;
use App\Services\Auth\Jwt;
use App\Services\Http\HttpClient;

const GOOGLE_TEST_CLIENT = '123-test.apps.googleusercontent.com';

/** A test RSA key pair and its public JWK. */
function google_test_key(): array
{
    static $key = null;
    if ($key === null) {
        $pk = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $details = openssl_pkey_get_details($pk);
        $key = [$pk, ['kty' => 'RSA', 'kid' => 'test-kid', 'alg' => 'RS256', 'use' => 'sig',
            'n' => Jwt::b64encode($details['rsa']['n']), 'e' => Jwt::b64encode($details['rsa']['e'])]];
    }
    return $key;
}

function google_id_token(array $claims, string $kid = 'test-kid'): string
{
    [$pk] = google_test_key();
    $claims += ['iss' => 'https://accounts.google.com', 'aud' => GOOGLE_TEST_CLIENT, 'sub' => 'g-1', 'email' => 'maria@gmail.com',
        'email_verified' => true, 'name' => 'Maria K', 'iat' => time(), 'exp' => time() + 3600, 'nonce' => 'n1'];
    $input = Jwt::b64encode(json_encode(['alg' => 'RS256', 'kid' => $kid, 'typ' => 'JWT'])) . '.' . Jwt::b64encode(json_encode($claims));
    openssl_sign($input, $sig, $pk, OPENSSL_ALGO_SHA256);
    return $input . '.' . Jwt::b64encode($sig);
}

/** Fake Google: the JWKS endpoint and a token endpoint that returns $idToken. */
function fake_google(?string &$idToken, array &$calls = []): void
{
    HttpClient::fake(function (string $method, string $url, array $fields) use (&$idToken, &$calls) {
        $calls[] = [$method, $url, $fields];
        if ($url === GoogleOAuth::JWKS_URL) {
            return ['status' => 200, 'headers' => ['cache-control' => 'public, max-age=3600'], 'body' => json_encode(['keys' => [google_test_key()[1]]])];
        }
        if ($url === GoogleOAuth::TOKEN_URL) {
            return ['status' => 200, 'headers' => [], 'body' => json_encode(['id_token' => $idToken, 'access_token' => 'x'])];
        }
        return ['status' => 404, 'headers' => [], 'body' => ''];
    });
}

function google_client(): GoogleOAuth
{
    return new GoogleOAuth(GOOGLE_TEST_CLIENT, 'secret', 'https://tickets.test/auth/google/callback', temp_dir('cache'));
}

test('jwt: a JWK becomes a working PEM key and signatures are checked', function () {
    $token = google_id_token([]);
    $claims = Jwt::decodeRs256($token, [google_test_key()[1]]);
    assert_same('g-1', $claims['sub']);
    $tampered = explode('.', $token);
    $tampered[1] = Jwt::b64encode(json_encode(['sub' => 'admin']));
    assert_throws(RuntimeException::class, fn () => Jwt::decodeRs256(implode('.', $tampered), [google_test_key()[1]]));
    assert_throws(RuntimeException::class, fn () => Jwt::decodeRs256('a.b', []));
});

test('google id token: issuer, audience, expiry and nonce are enforced', function () {
    $token = null;
    fake_google($token);
    $google = google_client();
    assert_same('g-1', $google->verifyIdToken(google_id_token([]), 'n1')['sub']);
    foreach ([['iss' => 'https://evil.test'], ['aud' => 'other-client'], ['exp' => time() - 3600], ['nonce' => 'other']] as $bad) {
        assert_throws(RuntimeException::class, fn () => $google->verifyIdToken(google_id_token($bad), 'n1'), json_encode($bad));
    }
});

test('google keys are cached and refreshed when the key id is unknown', function () {
    $token = null;
    $calls = [];
    fake_google($token, $calls);
    $google = google_client();
    $google->verifyIdToken(google_id_token([]), 'n1');
    $google->verifyIdToken(google_id_token([]), 'n1');
    assert_same(1, count($calls), 'second check uses the cache');
    assert_throws(RuntimeException::class, fn () => $google->verifyIdToken(google_id_token([], 'rotated-kid'), 'n1'));
    assert_same(2, count($calls), 'an unknown kid triggers one refresh');
});

test('account matching: by google id, then verified email, else a new buyer', function () {
    fresh_db();
    $profile = ['sub' => 'g-1', 'email' => 'maria@gmail.com', 'email_verified' => true, 'name' => 'Maria K'];
    $new = AuthController::userForGoogle($profile);
    assert_same('buyer', $new['role']);
    assert_same(null, $new['password_hash']);
    assert_true($new['email_verified_at'] !== null);
    assert_same((int) $new['id'], (int) AuthController::userForGoogle($profile)['id'], 'same sub, same user');

    $staffId = User::create('Staff', 'staff@example.com', 'long enough password', 'staff');
    $linked = AuthController::userForGoogle(['sub' => 'g-2', 'email' => 'staff@example.com', 'email_verified' => true, 'name' => '']);
    assert_same($staffId, (int) $linked['id']);
    assert_true($linked['password_hash'] !== null, 'a verified account keeps its password');

    assert_same(null, AuthController::userForGoogle(['sub' => 'g-3', 'email' => 'x@gmail.com', 'email_verified' => false, 'name' => '']));
    assert_same(null, AuthController::userForGoogle(['sub' => 'g-4', 'email' => 'staff@example.com', 'email_verified' => true, 'name' => '']),
        'an email already linked to another Google account is not taken over');
});

test('linking google to an unverified account drops the untrusted password', function () {
    fresh_db();
    $id = User::createBuyer('Squatter', 'maria@gmail.com', 'attacker password', 'el');
    $user = AuthController::userForGoogle(['sub' => 'g-1', 'email' => 'maria@gmail.com', 'email_verified' => true, 'name' => 'Maria']);
    assert_same($id, (int) $user['id']);
    assert_same(null, $user['password_hash']);
    assert_same(Auth::FAILED, Auth::attempt('maria@gmail.com', 'attacker password', '1.1.1.1'));
});

test('full google flow: start, callback, sign-in and return to the booking page', function () {
    installed_app();
    Setting::setMany(['google.client_id' => GOOGLE_TEST_CLIENT, 'google.client_secret' => 'secret']);
    $token = null;
    $calls = [];
    fake_google($token, $calls);

    $start = http('GET', '/auth/google', [], ['next' => '/e/island-fest/book']);
    $location = $start->headers['Location'];
    assert_contains('https://accounts.google.com/o/oauth2/v2/auth?', $location);
    parse_str((string) parse_url($location, PHP_URL_QUERY), $q);
    assert_same(GOOGLE_TEST_CLIENT, $q['client_id']);
    assert_same('S256', $q['code_challenge_method']);
    assert_same('https://tickets.example.com/auth/google/callback', $q['redirect_uri']);

    $token = google_id_token(['nonce' => $q['nonce']]);
    $res = http('GET', '/auth/google/callback', [], ['state' => $q['state'], 'code' => 'abc']);
    assert_same('/e/island-fest/book', $res->headers['Location']);
    assert_same('maria@gmail.com', Auth::user()['email']);
    $exchange = array_values(array_filter($calls, fn ($c) => $c[1] === GoogleOAuth::TOKEN_URL))[0][2];
    assert_same(43 <= strlen($exchange['code_verifier']), true);
    assert_same(Jwt::b64encode(hash('sha256', $exchange['code_verifier'], true)), $q['code_challenge']);
});

test('google callback rejects a wrong state and a replayed one', function () {
    installed_app();
    Setting::setMany(['google.client_id' => GOOGLE_TEST_CLIENT, 'google.client_secret' => 'secret']);
    $token = null;
    fake_google($token);
    $start = http('GET', '/auth/google');
    parse_str((string) parse_url($start->headers['Location'], PHP_URL_QUERY), $q);
    $token = google_id_token(['nonce' => $q['nonce']]);
    assert_same('/login', http('GET', '/auth/google/callback', [], ['state' => 'forged', 'code' => 'abc'])->headers['Location']);
    assert_false(Auth::check());
    assert_same('/login', http('GET', '/auth/google/callback', [], ['state' => $q['state'], 'code' => 'abc'])->headers['Location'],
        'the state was consumed by the first (failed) callback');
});

test('the google button shows only when configured', function () {
    installed_app();
    assert_false(str_contains(http('GET', '/login')->body, '/auth/google'));
    assert_same(404, http('GET', '/auth/google')->status);
    Setting::setMany(['google.client_id' => GOOGLE_TEST_CLIENT, 'google.client_secret' => 'secret']);
    assert_contains('/auth/google', http('GET', '/login')->body);
});
