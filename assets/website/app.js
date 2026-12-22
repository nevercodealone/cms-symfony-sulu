import "./styles/app.css";
import './bootstrap.js';
import { initCarousels } from 'flowbite';

document.addEventListener('input', function(e) {
    if (e.target.id === 'contact-message') {
        var len = e.target.value.length;
        var max = parseInt(e.target.getAttribute('maxlength') || '0', 10);
        var counter = document.getElementById('msg-counter');
        if (counter) {
            counter.textContent = len + ' / ' + max;
            counter.className = len > max ? 'text-red-500' : len > max * 0.83 ? 'text-amber-500' : 'text-gray-400';
        }
    }
});

document.addEventListener('blur', function(e) {
    if (e.target.id === 'contact-email' && e.target.value.length > 0) {
        var hint = document.getElementById('email-hint');
        if (hint) {
            hint.classList.toggle('hidden', e.target.checkValidity());
        }
    }
}, true);

document.addEventListener('DOMContentLoaded', function() {
  setTimeout(() => {
    initCarousels();
  }, 100);
});

// CTA event tracking: every link rendered by
// templates/includes/tailwind/includes/cta.html.twig carries data-cta
// (Matomo category) and data-cta-label (Matomo action). The page path is the
// event name. Production host only
// (openspec/changes/add-excerpt-hero-event-tracking).
document.addEventListener('click', function (event) {
    var link = event.target.closest('[data-cta]');
    if (!link) {
        return;
    }
    if (window.location.hostname !== 'nevercodealone.de' || window.location.pathname.indexOf('/admin') === 0) {
        return;
    }
    window._paq = window._paq || [];
    window._paq.push([
        'trackEvent',
        link.dataset.cta,
        link.dataset.ctaLabel,
        window.location.pathname
    ]);
});
