<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\EventForm;
use App\Services\Content\Yaml;
use App\Services\Forms\FormBuilder;
use App\Services\Forms\FormDefinition;
use App\Services\Media\ImageService;

function fixture_form(): string
{
    return (string) file_get_contents(BASE_PATH . '/tests/fixtures/forms/island-dance-festival.yaml');
}

test('form builder: the reference form survives JSON → YAML unchanged', function () {
    $data = FormBuilder::data(fixture_form());
    $json = json_encode($data, JSON_UNESCAPED_UNICODE);
    $yaml = FormBuilder::toYaml(FormBuilder::fromJson($json));
    $back = Yaml::parse($yaml);
    unset($data['quotas']); // an empty quotas map is left out
    assert_same($data, $back);
    assert_contains('{ label: "Super Early Bird", price: 36000, until: "2026-12-31" }', $yaml);
    assert_contains('# Booking form, saved from the visual builder', $yaml);
    FormDefinition::fromYaml($yaml);
});

test('form builder: compact YAML round-trips awkward strings', function () {
    $value = ['a' => [
        ['id' => 'x', 'label' => ['el' => 'Ναι, «όχι»: ίσως', 'en' => 'yes']],
        ['id' => 'y', 'label' => 'say "hi" # not a comment', 'n' => '42', 'f' => '1.5', 't' => 'true', 'nul' => 'null'],
        ['id' => 'z', 'label' => "two\nlines", 'list' => ['[a]', '{b}', 'c, d', '', ' lead'], 'empty' => []],
        ['k' => -3, 'b' => false, 'n' => null, 'd' => '2027-02-14T23:59:59'],
    ], 'long' => str_repeat('long words ', 20)];
    assert_same($value, Yaml::parse(Yaml::dump($value, true)));
});

test('form builder: every template is a valid form', function () {
    foreach (FormBuilder::TEMPLATES as $name) {
        $form = FormDefinition::fromYaml((string) FormBuilder::templateYaml($name));
        assert_true(count($form->packages()) + count($form->ticketTypes()) > 0, $name);
        FormDefinition::fromYaml(FormBuilder::toYaml(FormBuilder::templates()[$name]));
    }
    assert_same(null, FormBuilder::templateYaml('../../config'));
});

test('form builder: the page opens in the builder, with the YAML editor one click away', function () {
    installed_app();
    sample_event();
    sign_in_admin();
    EventForm::save('island-fest', fixture_form());
    $page = http('GET', '/admin/events/island-fest/form');
    assert_same(200, $page->status);
    assert_contains('data-form-builder', $page->body);
    assert_contains('id="fb-data"', $page->body);
    assert_contains('Super Early Bird', $page->body);
    assert_contains('form-builder.js', $page->body);
    $yaml = http('GET', '/admin/events/island-fest/form', [], ['mode' => 'yaml']);
    assert_contains('data-form-editor', $yaml->body);
    // A file whose YAML cannot be read at all opens in the YAML editor, to be fixed there.
    file_put_contents(EventForm::path('island-fest'), "steps: [unclosed\n");
    assert_contains('data-form-editor', http('GET', '/admin/events/island-fest/form')->body);
});

test('form builder: saving JSON writes checked YAML, keeps unknown keys, and refuses errors', function () {
    installed_app();
    sample_event();
    sign_in_admin();
    $data = FormBuilder::data(fixture_form());
    $data['steps'][0]['blocks'][0]['options'][2]['custom_note'] = 'kept';
    $data['steps'][0]['blocks'][0]['options'][2]['tiers'][0]['price'] = 9900;
    $res = post('/admin/events/island-fest/form', ['json' => json_encode($data)]);
    assert_same('/admin/events/island-fest/form', $res->headers['Location']);
    $saved = EventForm::load('island-fest');
    assert_same(9900, $saved->packages()['full']['tiers'][0]['price']);
    assert_same('kept', $saved->packages()['full']['custom_note']);

    $before = EventForm::yaml('island-fest');
    $data['steps'][0]['blocks'][0]['options'][2]['tiers'][0]['price'] = 99.5;
    $res = post('/admin/events/island-fest/form', ['json' => json_encode($data)]);
    assert_same(422, $res->status);
    assert_contains('tiers[0].price: must be a whole number of cents', $res->body);
    assert_contains('data-form-builder', $res->body, 'the builder comes back with the errors');
    assert_same($before, EventForm::yaml('island-fest'), 'nothing written');

    $res = post('/admin/events/island-fest/form', ['json' => '[1,2']);
    assert_same(422, $res->status);
    assert_same($before, EventForm::yaml('island-fest'));
});

test('form builder: preview takes JSON and the preview form quotes from it', function () {
    installed_app();
    sample_event();
    sign_in_admin();
    $json = json_encode(FormBuilder::data(fixture_form()));
    $data = json_decode(post('/admin/events/island-fest/form/preview', ['json' => $json, 'at' => '2027-02-14T12:00'])->body, true);
    assert_true($data['ok']);
    assert_contains('5-Day Pass LOVE OFFER', $data['html']);
    $data = json_decode(post('/admin/events/island-fest/form/preview', ['json' => '{"steps": []}'])->body, true);
    assert_false($data['ok']);
    assert_contains('steps: add at least one step', implode("\n", $data['errors']));
    assert_same(null, EventForm::yaml('island-fest'), 'preview saves nothing');
});

test('events: duplicate copies page, images and form as a new draft', function () {
    installed_app();
    sample_event();
    sign_in_admin();
    $file = ImageService::store(test_jpeg(), Event::uploadsDir('island-fest'));
    $event = Event::find('island-fest');
    $event['hero']['image'] = $file;
    Event::save($event);
    EventForm::save('island-fest', fixture_form());

    $res = post('/admin/events/island-fest/duplicate');
    assert_same('/admin/events/island-fest-copy', $res->headers['Location']);
    $copy = Event::find('island-fest-copy');
    assert_same('draft', $copy['status']);
    assert_same('Island Fest (copy)', $copy['title']['en']);
    assert_same('Φεστιβάλ Νησιού (αντίγραφο)', $copy['title']['el']);
    assert_same($file, $copy['hero']['image']);
    assert_true(is_file(Event::uploadsDir('island-fest-copy') . '/' . $file));
    assert_same(fixture_form(), EventForm::yaml('island-fest-copy'));
    assert_same('published', Event::find('island-fest')['status'], 'the original is untouched');

    post('/admin/events/island-fest/duplicate');
    assert_true(Event::find('island-fest-copy-2') !== null);
    assert_same(404, post('/admin/events/nope/duplicate')->status);
});
