<?php
/** @var array $event */
$text = tr($event['policies']);
if ($text === '') {
    return;
}
echo App\Core\View::render('public/blocks/_section', [
    'id' => 'policies',
    'heading' => t('event.policies'),
    'body' => App\Core\View::partial('markdown', ['html' => App\Services\Content\Markdown::toHtml($text)]),
]);
