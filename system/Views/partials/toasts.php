<?php /* Toasts: bottom-left, dismissable, auto-hide after 10 s. Filled by public/assets/js/app.js. */ ?>
<div id="toast-container"
     class="fixed bottom-4 left-4 right-4 sm:right-auto z-[60] flex flex-col gap-2 sm:w-96"
     aria-live="polite"
     data-flash="<?= e(json_encode(pull_flash(), JSON_UNESCAPED_UNICODE)) ?>"></div>
<template id="toast-template">
    <div class="relative overflow-hidden rounded-lg px-4 pt-3 pb-4 text-sm text-white shadow-lg" role="status">
        <div class="flex items-start justify-between gap-3">
            <span data-toast-message></span>
            <button type="button" data-toast-close class="shrink-0 opacity-70 hover:opacity-100" aria-label="<?= e(t('app.close')) ?>">✕</button>
        </div>
        <div class="absolute bottom-0 left-0 h-1 w-full bg-white/30">
            <div data-toast-bar class="h-full w-full bg-white/80"></div>
        </div>
    </div>
</template>
