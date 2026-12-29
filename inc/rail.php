<?php
/* Lab: section rail on wide screens, built from the headings on the page. */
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
    nav.className = 'lbx-rail';
    nav.setAttribute('aria-label', 'Profile sections');
    heads.forEach(function (h, i) {
        h.id = h.id || 'section-' + i;
        var a = document.createElement('a');
        a.href = '#' + h.id;
        a.textContent = h.firstChild.textContent;
        nav.appendChild(a);
        links.push(a);
    });
    document.body.appendChild(nav);
    function mark() {
        var now = 0;
        heads.forEach(function (h, i) { if (h.getBoundingClientRect().top < 200) now = i; });
        if (window.innerHeight + window.scrollY >= document.body.scrollHeight - 4) now = heads.length - 1;
        links.forEach(function (a, i) { a.classList.toggle('is-current', i === now); });
    }
    addEventListener('scroll', mark, { passive: true });
    mark();
})();
</script>
    <?php
});
