<?php
/* Lab: section rail on wide screens, and a sticky section bar on phones, built from the headings on the page. */
defined('ABSPATH') || exit;

add_action('wp_footer', function () {
    if (!is_singular('members')) return;
    ?>
<script>
(function () {
    var box = document.querySelector('.lbx-profile'), side = box && box.querySelector(':scope > aside');
    function headerBottom() {
        var admin = document.getElementById('wpadminbar');
        var bars = [].filter.call(document.querySelectorAll('.wp-block-kadence-header .kb-header-container'), function (e) { return e.offsetHeight; });
        return (bars[0] ? bars[0].offsetHeight : 0) + (admin ? admin.offsetHeight : 0);
    }
    function pin() {
        var photo = side.querySelector('.lbx-media');
        side.style.top = side.style.maxHeight = photo.style.width = '';
        side.classList.remove('is-compact');
        if (innerWidth < 601) return;
        var under = headerBottom() + 16;
        function excess() { return under + side.offsetHeight + 16 - innerHeight; }
        // The photo always stays in view: it shrinks to fit, moves beside the name if it would get too small,
        // and only then does the column scroll by itself
        if (excess() > 0) {
            var width = Math.floor((photo.offsetHeight - excess()) * 4 / 5);
            if (width >= 150) photo.style.width = width + 'px';
            else side.classList.add('is-compact');
        }
        if (excess() > 0) side.style.maxHeight = innerHeight - under - 16 + 'px';
        side.style.top = under + 'px';
    }
    if (side) {
        addEventListener('load', pin); addEventListener('resize', pin); pin();
        // The site header gets lower once it sticks
        addEventListener('scroll', function stuck() {
            if (!document.querySelector('.wp-block-kadence-header .item-is-fixed')) return;
            removeEventListener('scroll', stuck);
            pin();
        }, { passive: true });
    }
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
    var current;
    function mark() {
        box.style.setProperty('--lab-top', Math.floor(headerBottom()) + 'px'); // the phone bar sits right under the header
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
