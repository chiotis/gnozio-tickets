<?php

declare(strict_types=1);

use App\Core\Router;

test('matches a static route', function () {
    $r = new Router();
    $r->get('/admin', ['C', 'index']);
    $m = $r->match('GET', '/admin/');
    assert_same(200, $m['status']);
    assert_same(['C', 'index'], $m['route']['handler']);
});

test('extracts named parameters', function () {
    $r = new Router();
    $r->get('/e/{slug}/book', ['C', 'book']);
    $m = $r->match('GET', '/e/naxos-2027/book');
    assert_same(['slug' => 'naxos-2027'], $m['params']);
});

test('parameters do not cross a slash', function () {
    $r = new Router();
    $r->get('/e/{slug}', ['C', 'show']);
    assert_same(404, $r->match('GET', '/e/a/b')['status']);
});

test('returns 405 when only the method differs', function () {
    $r = new Router();
    $r->get('/login', ['C', 'show']);
    assert_same(405, $r->match('DELETE', '/login')['status']);
});

test('HEAD is served by GET routes', function () {
    $r = new Router();
    $r->get('/', ['C', 'home']);
    assert_same(200, $r->match('HEAD', '/')['status']);
});

test('POST routes always get the csrf middleware first', function () {
    $r = new Router();
    $r->post('/logout', ['C', 'logout'], ['auth']);
    assert_same(['csrf', 'auth'], $r->match('POST', '/logout')['route']['middleware']);
});
