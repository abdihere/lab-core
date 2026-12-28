<?php
/* Lab: section rail on wide screens, built from the headings on the page. */
defined('ABSPATH') || exit;

add_action('wp_footer', function () {
    if (!is_singular('members')) return;
    ?>
<script>
(function () {
    var heads = document.querySelectorAll('.lbx-main h2');
    if (heads.length < 3) return;
    var nav = document.createElement('nav'), links = [];
    nav.className = 'lbx-rail';
    nav.setAttribute('aria-label', 'Profile sections');
    heads.forEach(function (h, i) {
        h.id = h.id || 'section-' + i;
        var a = document.createElement('a');
        a.href = '#' + h.id;
        a.textContent = h.textContent;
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
