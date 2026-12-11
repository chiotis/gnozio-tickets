<?php
/** Free Markdown section (no raw HTML: it is escaped like every other text). @var array $event */
$body = tr($event['custom']['body']);
if ($body === '') {
    return;
}
echo App\Core\View::render('public/blocks/_section', [
    'id' => 'more',
    'heading' => tr($event['custom']['title']) ?: t('event.more'),
    'body' => App\Core\View::partial('markdown', ['html' => App\Services\Content\Markdown::toHtml($body)]),
]);
