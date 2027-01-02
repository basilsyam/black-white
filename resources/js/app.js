import './bootstrap';
import './bw-async';
import './ui-alerts';
import './accounts';
import './phone-field';
import './gallery';
import './search';
import './coupon';
import './cart';
import './offer-interactive';
import './share';
import './notifications';
import './pwa';
import './f01-hero';
import './f01-header';
import './product-card';

const backToTopBtn = document.querySelector('[data-bw-back-to-top]');
if (backToTopBtn) {
    const syncBackToTop = () => { backToTopBtn.hidden = window.scrollY <= 360; };
    window.addEventListener('scroll', syncBackToTop, { passive: true });
    syncBackToTop();
    backToTopBtn.addEventListener('click', () => {
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        window.scrollTo({ top: 0, behavior: reduced ? 'auto' : 'smooth' });
    });
}
import './f11-product';
import './offer-countdown';
import './f15-f16';
import './f19-resilience';
import './password-toggle';
