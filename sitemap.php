<?php
require_once __DIR__ . '/includes/bootstrap.php';
header('Content-Type: application/xml; charset=utf-8');

$pages = array(
    array('index.php',        '1.0', 'weekly'),
    array('categories.php',   '0.9', 'weekly'),
    array('how-it-works.php', '0.8', 'monthly'),
    array('eligibility.php',  '0.8', 'monthly'),
    array('about.php',        '0.6', 'monthly'),
    array('faq.php',          '0.7', 'monthly'),
    array('contact.php',      '0.6', 'monthly'),
    array('register.php',     '0.9', 'monthly'),
    array('login.php',        '0.4', 'yearly'),
    array('privacy.php',      '0.3', 'yearly'),
    array('terms.php',        '0.3', 'yearly'),
);

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

foreach ($pages as $p) {
    echo "  <url>\n";
    echo '    <loc>' . e(url($p[0])) . "</loc>\n";
    echo '    <changefreq>' . $p[2] . "</changefreq>\n";
    echo '    <priority>' . $p[1] . "</priority>\n";
    echo "  </url>\n";
}

// One anchor entry per visible donor category.
foreach (categories_active() as $c) {
    echo "  <url>\n";
    echo '    <loc>' . e(url('categories.php#' . $c['slug'])) . "</loc>\n";
    echo "    <changefreq>monthly</changefreq>\n";
    echo "    <priority>0.7</priority>\n";
    echo "  </url>\n";
}

echo '</urlset>';
