<?php
/* Lab: section rail on wide screens, and a sticky section bar on phones, built from the headings on the page. */
defined('ABSPATH') || exit;

add_action('wp_footer', function () {
    if (!is_singular('members')) return;
    ?>
<script>
(function () {
    var box = document.querySelector('.lbx-profile'), side = box && box.querySelector(':scope > aside');
    function pin() {
        side.style.top = '';
        if (innerWidth < 601) return;
        var top = box.getBoundingClientRect().top + scrollY;
        // A column taller than the screen scrolls up to its last line, then stays
        side.style.top = Math.min(top, innerHeight - side.offsetHeight - 16) + 'px';
    }
    if (side) { addEventListener('load', pin); addEventListener('resize', pin); pin(); }
    var heads = document.querySelectorAll('.lbx-main h2');
    if (heads.length < 3) return;
    var nav = document.createElement('nav'), links = [];
    nav.className = 'lbx-rail content-bg';
    nav.setAttribute('aria-label', 'Profile sections');
    heads.forEach(function (h, i) {
        h.id = h.id || 'section-' + i;
        var a = document.createElement('a');
        a.href = '#' + h.id;
        a.textContent = h.firstChild.textContent;
        nav.appendChild(a);
        links.push(a);
    });
    box.insertBefore(nav, box.querySelector('.lbx-main'));
    // The theme's own anchor scrolling ignores the bar and would stop with the heading behind it
    nav.addEventListener('click', function (e) {
        var a = e.target.closest('a');
        if (!a) return;
        e.preventDefault();
        e.stopPropagation();
        document.querySelector(a.hash).scrollIntoView({ behavior: 'smooth' }); // the sticky header misplaces itself after an instant jump
        history.replaceState(null, '', a.hash);
    }, true);
    // The phone bar sits right under the site header, which only becomes fixed once the page scrolls
    function place() {
        var fixed = document.querySelector('.wp-block-kadence-header .item-is-fixed'), admin = document.getElementById('wpadminbar');
        var bars = [].filter.call(document.querySelectorAll('.wp-block-kadence-header .kb-header-container'), function (e) { return e.offsetHeight; });
        var top = fixed ? fixed.getBoundingClientRect().bottom : (bars[0] ? bars[0].offsetHeight : 0) + (admin ? admin.offsetHeight : 0);
        box.style.setProperty('--lab-top', Math.floor(top) + 'px');
    }
    var current;
    function mark() {
        place();
        var now = 0, line = parseFloat(getComputedStyle(heads[0]).scrollMarginTop)
            + (parseFloat(getComputedStyle(document.documentElement).scrollPaddingTop) || 0) + 20; // WordPress pads for its admin bar
        heads.forEach(function (h, i) { if (h.getBoundingClientRect().top < line) now = i; });
        if (window.innerHeight + window.scrollY >= document.body.scrollHeight - 4) now = heads.length - 1;
        if (now === current) return;
        current = now;
        links.forEach(function (a, i) { a.classList.toggle('is-current', i === now); });
        nav.scrollTo({ left: links[now].offsetLeft - 24 }); // keep the current section visible in the phone bar
    }
    addEventListener('scroll', mark, { passive: true });
    addEventListener('resize', mark);
    mark();
})();
</script>
    <?php
});
