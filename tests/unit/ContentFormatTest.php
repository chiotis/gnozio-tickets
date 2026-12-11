<?php

declare(strict_types=1);

use App\Services\Content\FrontMatter;
use App\Services\Content\Markdown;
use App\Services\Content\Yaml;
use App\Services\Content\YamlException;

test('yaml parses maps, lists, scalars and flow collections', function () {
    $v = Yaml::parse(<<<'Y'
        # comment
        title: {el: "Φεστιβάλ", en: 'It''s on'}
        count: 12
        price: 9.5
        on: true
        off: false
        nothing:
        tilde: ~
        tags: [a, "b, c", 3]
        url: https://example.com/a#b   # trailing comment
        time: '10:00'
        list:
        - x
        - y
        Y);
    assert_same(['el' => 'Φεστιβάλ', 'en' => "It's on"], $v['title']);
    assert_same(12, $v['count']);
    assert_same(9.5, $v['price']);
    assert_true($v['on']);
    assert_false($v['off']);
    assert_same(null, $v['nothing']);
    assert_same(null, $v['tilde']);
    assert_same(['a', 'b, c', 3], $v['tags']);
    assert_same('https://example.com/a#b', $v['url']);
    assert_same('10:00', $v['time']);
    assert_same(['x', 'y'], $v['list']);
});

test('yaml parses nested lists of maps and block scalars', function () {
    $v = Yaml::parse(<<<'Y'
        blocks:
          - type: faq
            items:
              - q: {el: Ερώτηση;, en: Question?}
                a: "Answer # not a comment"
          - type: about
            text: |
              Line one

              Line two: with colon
            folded: >-
              a
              b
        Y);
    assert_same('faq', $v['blocks'][0]['type']);
    assert_same('Question?', $v['blocks'][0]['items'][0]['q']['en']);
    assert_same('Answer # not a comment', $v['blocks'][0]['items'][0]['a']);
    assert_same("Line one\n\nLine two: with colon\n", $v['blocks'][1]['text']);
    assert_same('a b', $v['blocks'][1]['folded']);
});

test('yaml dump and parse round-trip awkward values', function () {
    $data = [
        'plain' => 'hello world',
        'numberish' => '0123',
        'boolish' => 'true',
        'nullish' => 'null',
        'colon' => 'a: b',
        'hash' => 'a #b',
        'quote' => 'say "hi"',
        'lead' => '- not a list',
        'empty' => '',
        'multi' => "line 1\nline 2\n",
        'multi_no_end' => "line 1\n\nline 3",
        'spaces' => "  indented\nx",
        'int' => 5,
        'float' => 1.5,
        'bool' => false,
        'null' => null,
        'empty_list' => [],
        'list_of_maps' => [['a' => 1, 'b' => ['c' => 'd']], ['a' => 2]],
        'nested_lists' => [[1, 2], [3]],
        'greek' => 'Καλημέρα: κόσμε',
        'url' => 'https://x.test/?a=1&b=2#c',
        'hex' => '#0f766e',
    ];
    assert_same($data, Yaml::parse(Yaml::dump($data)));
});

test('yaml reports the line of a syntax error', function () {
    $e = assert_throws(YamlException::class, fn () => Yaml::parse("a: 1\n  b: 2\nc: 3"));
    assert_contains('line 2', $e->getMessage());
    assert_throws(YamlException::class, fn () => Yaml::parse('a: "unclosed'));
    assert_throws(YamlException::class, fn () => Yaml::parse('a: [1, 2'));
});

test('front matter splits data and body, and builds it back', function () {
    [$data, $body] = FrontMatter::parse("---\ntitle: Hi\n---\n\n# Body\n");
    assert_same(['title' => 'Hi'], $data);
    assert_same("# Body\n", $body);
    [$data, $body] = FrontMatter::parse(FrontMatter::build(['a' => ['b' => 1]], "text\n"));
    assert_same(['a' => ['b' => 1]], $data);
    assert_same("text\n", $body);
    assert_same([[], 'no front matter'], FrontMatter::parse('no front matter'));
});

test('markdown renders the safe subset and escapes html', function () {
    $html = Markdown::toHtml("# Title\nHello **world** <script>alert(1)</script>\n\n- a [link](https://x.com?a=1&b=2)\n- `co*de*`\n\n1. one\n\n> quote");
    assert_contains('<h2>Title</h2>', $html);
    assert_contains('<strong>world</strong>', $html);
    assert_contains('&lt;script&gt;', $html);
    assert_false(str_contains($html, '<script>'));
    assert_contains('<a href="https://x.com?a=1&amp;b=2" rel="noopener noreferrer" target="_blank">link</a>', $html);
    assert_contains('<code>co*de*</code>', $html);
    assert_contains('<ol><li>one</li></ol>', $html);
    assert_contains('<blockquote><p>quote</p></blockquote>', $html);
});

test('markdown refuses javascript links and keeps snake_case words', function () {
    $html = Markdown::toHtml('[x](javascript:alert(1)) and [y](" onmouseover="a) my_var_name');
    assert_false(str_contains($html, 'href="javascript'));
    assert_false(str_contains($html, 'onmouseover="'));
    assert_contains('my_var_name', $html);
});
