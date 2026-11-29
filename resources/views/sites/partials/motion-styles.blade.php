<style>
    /* ===== Chosen animations (see SiteMotion) ===== */
    body { --motion-time: .8s; }
    body[data-motion-speed="slow"] { --motion-time: 1.3s; }
    body[data-motion-speed="fast"] { --motion-time: .45s; }
    body[data-motion-load="fade"] { --motion-load: sm-fade; }
    body[data-motion-load="rise"] { --motion-load: sm-rise; }
    body[data-motion-load="zoom"] { --motion-load: sm-zoom; }
    body[data-motion-load="slide"] { --motion-load: sm-left; }
    [data-sm="fade"] { --sm-effect: sm-fade; }
    [data-sm="rise"] { --sm-effect: sm-rise; }
    [data-sm="zoom"] { --sm-effect: sm-zoom; }
    [data-sm="left"] { --sm-effect: sm-left; }
    [data-sm="right"] { --sm-effect: sm-right; }

    @keyframes sm-fade { from { opacity: 0; } }
    @keyframes sm-rise { from { opacity: 0; translate: 0 2.5rem; } }
    @keyframes sm-zoom { from { opacity: 0; scale: .88; } }
    @keyframes sm-left { from { opacity: 0; translate: -3.5rem 0; } }
    @keyframes sm-right { from { opacity: 0; translate: 3.5rem 0; } }
    @keyframes sm-ken-burns { from { scale: 1; } to { scale: 1.12; } }

    @media screen and (prefers-reduced-motion: no-preference) {
        /* The first screen arrives one line after another. */
        body[data-motion-load] .hero .container > * { animation: var(--motion-load) var(--motion-time) cubic-bezier(.22, 1, .36, 1) backwards; }
        body[data-motion-load] .hero .container > :nth-child(2) { animation-delay: .12s; }
        body[data-motion-load] .hero .container > :nth-child(3) { animation-delay: .24s; }
        body[data-motion-load] .hero .container > :nth-child(4) { animation-delay: .36s; }
        body[data-motion-load] .hero .container > :nth-child(n+5) { animation-delay: .48s; }

        body[data-motion-hero-zoom] .hero .hero-image { animation: sm-ken-burns 18s ease-in-out infinite alternate; }
        /* That photo sits above the text, so growing it would cover the words. */
        body[data-motion-hero-zoom].hero-v-photo-top .hero:not(.page-hero) .hero-image { animation: none; }

        .sm-pending { opacity: 0 !important; }
        .sm-play { animation: var(--sm-effect, sm-fade) var(--motion-time) cubic-bezier(.22, 1, .36, 1) var(--sm-delay, 0ms) backwards !important; }

        @media (hover: hover) {
            body[data-motion-hover] :is(.service, .why-point, .process-step, .review-card, .faq details, .gallery-item img) { transition: translate .25s ease, scale .25s ease, box-shadow .25s ease, transform .25s ease, border-color .2s ease, background .2s ease; }
            body[data-motion-hover="lift"] :is(.service, .why-point, .process-step, .review-card, .faq details):hover { translate: 0 -.45rem; box-shadow: 0 22px 40px -22px rgba(15, 23, 42, .45); }
            body[data-motion-hover="zoom"] :is(.service, .why-point, .process-step, .review-card, .faq details):hover { scale: 1.035; }
            body[data-motion-hover="glow"] :is(.service, .why-point, .process-step, .review-card, .faq details):hover { box-shadow: 0 0 0 2px var(--accent), 0 18px 40px -18px color-mix(in srgb, var(--accent) 70%, transparent); }
            body[data-motion-hover] .gallery-item:hover img { scale: 1.07; }
        }
    }

    /* Keep the page still while it is being edited; the editor's preview mode plays it. */
    html.sm-editing:not(.sm-preview-mode) body :is(.hero .container > *, .hero .hero-image) { animation: none !important; }
</style>
