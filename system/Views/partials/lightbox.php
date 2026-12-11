<dialog id="lightbox" class="m-auto max-h-full max-w-full bg-transparent p-0 backdrop:bg-black/90" aria-label="<?= e(t('event.gallery')) ?>">
    <form method="dialog" class="fixed right-3 top-3 z-10">
        <button class="rounded-full bg-black/60 px-3 py-1.5 text-lg text-white hover:bg-black" aria-label="<?= e(t('app.close')) ?>">✕</button>
    </form>
    <button type="button" data-lightbox-prev class="fixed left-2 top-1/2 z-10 -translate-y-1/2 rounded-full bg-black/60 px-3 py-2 text-xl text-white hover:bg-black" aria-label="<?= e(t('event.previous')) ?>">‹</button>
    <img data-lightbox-img src="data:," alt="" class="max-h-[90vh] max-w-[95vw] object-contain">
    <button type="button" data-lightbox-next class="fixed right-2 top-1/2 z-10 -translate-y-1/2 rounded-full bg-black/60 px-3 py-2 text-xl text-white hover:bg-black" aria-label="<?= e(t('event.next')) ?>">›</button>
</dialog>
