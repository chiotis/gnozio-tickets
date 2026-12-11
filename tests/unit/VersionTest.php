<?php

declare(strict_types=1);

use App\Services\Update\Version;

test('validates SemVer strings', function () {
    foreach (['0.1.0', '1.4.2', 'v1.5.0-beta.1', '10.20.30'] as $v) {
        assert_true(Version::isValid($v), $v);
    }
    foreach (['1.0', '01.0.0', '1.0.0.0', 'latest', ''] as $v) {
        assert_false(Version::isValid($v), $v);
    }
});

test('compares versions by SemVer precedence', function () {
    $ordered = ['0.1.0', '0.2.0', '0.10.0', '1.0.0-alpha', '1.0.0-alpha.1', '1.0.0-beta.2', '1.0.0-beta.10', '1.0.0', '1.0.1', '2.0.0'];
    for ($i = 0; $i < count($ordered) - 1; $i++) {
        assert_same(-1, Version::compare($ordered[$i], $ordered[$i + 1]), "{$ordered[$i]} < {$ordered[$i + 1]}");
        assert_same(1, Version::compare($ordered[$i + 1], $ordered[$i]));
    }
    assert_same(0, Version::compare('v1.2.3', '1.2.3'));
});

test('detects pre-releases', function () {
    assert_true(Version::isPrerelease('1.5.0-beta.1'));
    assert_false(Version::isPrerelease('1.5.0'));
});
