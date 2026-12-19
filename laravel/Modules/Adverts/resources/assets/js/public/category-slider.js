import Swiper from 'swiper';
import { Navigation, Pagination } from 'swiper/modules';
import 'swiper/css';

function initMiniSwiper(container) {
    if (container.dataset.swiperInit === '1') {
        return;
    }

    const slidesCount = container.querySelectorAll('.swiper-slide').length;
    if (slidesCount === 0) {
        return;
    }

    container.dataset.swiperInit = '1';

    const card = container.closest('.listing-mini-card');
    const prevEl = card?.querySelector('.listing-mini-prev');
    const nextEl = card?.querySelector('.listing-mini-next');
    const paginationEl = card?.querySelector('.listing-mini-pagination');

    new Swiper(container, {
        modules: [Navigation, Pagination],
        slidesPerView: 1,
        loop: slidesCount > 1,
        nested: true,
        navigation: prevEl && nextEl ? { prevEl, nextEl } : false,
        pagination: paginationEl
            ? {
                  el: paginationEl,
                  clickable: true,
              }
            : false,
    });
}

document.addEventListener('DOMContentLoaded', () => {
    const containers = document.querySelectorAll('.js-child-mini-swiper');
    if (!containers.length) {
        return;
    }

    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver(
            (entries) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        initMiniSwiper(entry.target);
                        observer.unobserve(entry.target);
                    }
                });
            },
            { rootMargin: '120px 0px' }
        );

        containers.forEach((el) => observer.observe(el));
    } else {
        containers.forEach(initMiniSwiper);
    }
});
