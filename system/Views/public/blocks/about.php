<?php
/** @var array $event */
$md = App\Models\Event::about($event);
if ($md === '') {
    return;
}
echo App\Core\View::render('public/blocks/_section', [
    'id' => 'about',
    'heading' => t('event.about'),
    'body' => App\Core\View::partial('markdown', ['html' => App\Services\Content\Markdown::toHtml($md)]),
]);
