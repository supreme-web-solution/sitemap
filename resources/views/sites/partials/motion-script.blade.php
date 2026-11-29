<script>
    (() => {
        const BLOCKS = 'main > section.block, main > div > section.block, .cta-band';
        const ITEMS = '.section-label, .section-title, .section-intro, .about-text, .mission-body, .prose, .services > *, .service-feature, .process-step, .why-point, .reviews-grid .review-card, .reviews-carousel, .reviews-marquee, .reviews-spotlight, .gallery > *, .faq > *, .area-chips, .hours, .map, .contact-form, .contact-aside, .contact-list, .about-portrait, .additional-services, .section-actions, .cta-band h2, .cta-band p, .cta-band .btn';
        const body = document.body;
        const still = window.matchMedia('(prefers-reduced-motion: reduce)');
        let observer = null;
        let stopParallax = null;

        const clear = (el) => {
            el.classList.remove('sm-pending', 'sm-play');
            el.removeAttribute('data-sm');
            el.style.removeProperty('--sm-delay');
        };

        const reveal = (el) => {
            const done = (event) => {
                if (event.target === el) {
                    el.removeEventListener('animationend', done);
                    clear(el);
                }
            };

            el.addEventListener('animationend', done);
            el.classList.replace('sm-pending', 'sm-play');
        };

        const revealOnScroll = () => {
            observer = new IntersectionObserver((entries) => {
                entries.filter((entry) => entry.isIntersecting).forEach((entry) => {
                    observer.unobserve(entry.target);
                    reveal(entry.target);
                });
            }, { threshold: 0.1, rootMargin: '0px 0px -6% 0px' });

            document.querySelectorAll(BLOCKS).forEach((block, position) => {
                let effect = block.closest('[data-motion]')?.dataset.motion || body.dataset.motionScroll;

                if (!effect || effect === 'none') {
                    return;
                }

                if (effect === 'alternate') {
                    effect = position % 2 === 0 ? 'left' : 'right';
                }

                const siblings = new Map();

                block.querySelectorAll(ITEMS).forEach((item) => {
                    // Something inside an animated element moves with it.
                    if (item.parentElement.closest(ITEMS)) {
                        return;
                    }

                    const order = siblings.get(item.parentElement) || 0;
                    siblings.set(item.parentElement, order + 1);
                    item.style.setProperty('--sm-delay', Math.min(order, 7) * 90 + 'ms');
                    item.dataset.sm = effect;
                    item.classList.add('sm-pending');
                    observer.observe(item);
                });
            });
        };

        // Background photos drift more slowly than the page.
        const parallax = () => {
            const photos = Array.from(document.querySelectorAll('.hero .hero-image, .cta-band__media'))
                .filter((photo) => getComputedStyle(photo).position === 'absolute');
            let queued = false;

            const move = () => {
                queued = false;

                photos.forEach((photo) => {
                    const box = photo.parentElement.getBoundingClientRect();

                    if (box.bottom < 0 || box.top > window.innerHeight) {
                        return;
                    }

                    if (photo.classList.contains('cta-band__media')) {
                        const limit = box.height * 0.15;
                        const offset = (window.innerHeight / 2 - box.top - box.height / 2) * 0.15;
                        photo.style.scale = '1.35';
                        photo.style.translate = '0 ' + Math.max(-limit, Math.min(limit, offset)) + 'px';
                    } else {
                        photo.style.translate = '0 ' + Math.max(0, -box.top) * 0.25 + 'px';
                    }
                });
            };

            const queue = () => {
                if (!queued) {
                    queued = true;
                    requestAnimationFrame(move);
                }
            };

            move();
            window.addEventListener('scroll', queue, { passive: true });
            window.addEventListener('resize', queue);

            return () => {
                window.removeEventListener('scroll', queue);
                window.removeEventListener('resize', queue);
                photos.forEach((photo) => {
                    photo.style.removeProperty('translate');
                    photo.style.removeProperty('scale');
                });
            };
        };

        const stop = () => {
            observer?.disconnect();
            observer = null;
            stopParallax?.();
            stopParallax = null;
            document.querySelectorAll('.sm-pending, .sm-play').forEach(clear);
        };

        const play = () => {
            stop();

            if (still.matches) {
                return;
            }

            if ('IntersectionObserver' in window) {
                revealOnScroll();
            }

            if (body.dataset.motionParallax) {
                stopParallax = parallax();
            }
        };

        window.smMotion = { play, stop };

        if (!@json((bool) $editing)) {
            play();
        }
    })();
</script>
