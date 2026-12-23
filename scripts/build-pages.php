<?php
/**
 * Static bilingual GitHub Pages documentation builder for DjongPHP.
 * Renders all 10 EN/ID chapters with sidebar nav, language switcher, prev/next pager,
 * code copy buttons, and clean table/list/link formatting.
 */
declare(strict_types=1);

$root = dirname(__DIR__);
$out = $root . '/dist-site';
$siteBase = 'https://sahabatservice.github.io/DjongPHP';
$repoUrl = 'https://github.com/sahabatservice/DjongPHP';

/** Recursively deletes a directory if it exists. */
function rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) ?: [] as $f) {
        if ($f === '.' || $f === '..') {
            continue;
        }
        $p = $dir . '/' . $f;
        is_dir($p) ? rrmdir($p) : unlink($p);
    }
    rmdir($dir);
}

function esc(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Extracts a concise plain-text description from Markdown content. */
function extractDescription(string $md, string $fallback): string
{
    $lines = explode("\n", str_replace("\r\n", "\n", $md));
    $inFence = false;
    $parts = [];
    foreach ($lines as $raw) {
        $t = trim($raw);
        if (str_starts_with($t, '```')) {
            $inFence = !$inFence;
            continue;
        }
        if ($inFence) {
            continue;
        }
        if ($t === '') {
            if ($parts !== []) {
                break;
            }
            continue;
        }
        if (preg_match('/^(#{1,6}\s|>|[-*]\s|\d+\.\s|\||---|\*\*\*|___|\*\*Languages:|\*\*Bahasa:)/', $t)) {
            if ($parts !== []) {
                break;
            }
            continue;
        }
        $parts[] = $t;
    }
    $plain = implode(' ', $parts);
    $plain = preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', $plain) ?? $plain;
    $plain = preg_replace('/`([^`]+)`/', '$1', $plain) ?? $plain;
    $plain = preg_replace('/\*\*([^*]+)\*\*/', '$1', $plain) ?? $plain;
    $plain = preg_replace('/\*([^*]+)\*/', '$1', $plain) ?? $plain;
    $plain = trim(preg_replace('/\s+/', ' ', $plain) ?? $plain);
    $text = $plain !== '' ? $plain : $fallback;
    if (strlen($text) > 160) {
        return rtrim(substr($text, 0, 157)) . '...';
    }
    return $text;
}

/** Builds SEO, Open Graph, Twitter Card, hreflang, and JSON-LD tags for `<head>`. */
function buildSeoHead(
    string $siteBase,
    string $repoUrl,
    string $title,
    string $description,
    string $lang,
    string $pagePath,
    string $enPath,
    string $idPath
): string {
    $fullTitle = $title . ' - DjongPHP';
    $canonicalUrl = $siteBase . '/' . $pagePath;
    $enUrl = $siteBase . '/' . $enPath;
    $idUrl = $siteBase . '/' . $idPath;
    $jsonLd = [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'SoftwareApplication',
                'name' => 'DjongPHP',
                'applicationCategory' => 'DeveloperApplication',
                'operatingSystem' => 'Cross-platform',
                'url' => $siteBase . '/',
                'codeRepository' => $repoUrl,
                'license' => 'https://opensource.org/licenses/MIT',
                'programmingLanguage' => 'PHP',
                'description' => 'Zero-dependency PHP 8.1+ full-stack framework with 0 Composer packages, Zero-API RPC, SSR, reactive Signals, and offline-first support.',
            ],
            [
                '@type' => 'TechArticle',
                'headline' => $fullTitle,
                'description' => $description,
                'url' => $canonicalUrl,
                'inLanguage' => $lang,
                'isPartOf' => [
                    '@type' => 'WebSite',
                    'name' => 'DjongPHP Documentation',
                    'url' => $siteBase . '/',
                ],
                'about' => [
                    '@type' => 'SoftwareApplication',
                    'name' => 'DjongPHP',
                ],
            ],
        ],
    ];
    $jsonLdScript = json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
    return "  <meta name=\"description\" content=\"" . esc($description) . "\" />\n"
        . "  <link rel=\"canonical\" href=\"" . esc($canonicalUrl) . "\" />\n"
        . "  <link rel=\"alternate\" hreflang=\"en\" href=\"" . esc($enUrl) . "\" />\n"
        . "  <link rel=\"alternate\" hreflang=\"id\" href=\"" . esc($idUrl) . "\" />\n"
        . "  <link rel=\"alternate\" hreflang=\"x-default\" href=\"" . esc($enUrl) . "\" />\n"
        . "  <meta property=\"og:type\" content=\"article\" />\n"
        . "  <meta property=\"og:title\" content=\"" . esc($fullTitle) . "\" />\n"
        . "  <meta property=\"og:description\" content=\"" . esc($description) . "\" />\n"
        . "  <meta property=\"og:url\" content=\"" . esc($canonicalUrl) . "\" />\n"
        . "  <meta property=\"og:site_name\" content=\"DjongPHP\" />\n"
        . "  <meta name=\"twitter:card\" content=\"summary\" />\n"
        . "  <meta name=\"twitter:title\" content=\"" . esc($fullTitle) . "\" />\n"
        . "  <meta name=\"twitter:description\" content=\"" . esc($description) . "\" />\n"
        . "  <script type=\"application/ld+json\">{$jsonLdScript}</script>\n";
}

function slugify(string $text): string
{
    $s = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $text) ?? ''));
    return trim($s, '-') ?: 'section';
}

/** Renders inline markdown (code spans, links, bold, italic) on already-escaped text. */
function renderInline(string $s): string
{
    // Protect inline code spans first so bold/link regexes do not alter code content.
    $placeholders = [];
    $s = preg_replace_callback('/`([^`]+)`/', static function (array $m) use (&$placeholders): string {
        $key = "\x00CODE" . count($placeholders) . "\x00";
        $placeholders[$key] = '<code>' . $m[1] . '</code>';
        return $key;
    }, $s) ?? $s;

    $s = preg_replace_callback('/\[([^\]]+)\]\(([^)]+)\)/', static function (array $m): string {
        $href = preg_replace('/\.md(#.*)?$/i', '.html$1', trim($m[2])) ?? trim($m[2]);
        return '<a href="' . $href . '">' . $m[1] . '</a>';
    }, $s) ?? $s;

    $s = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $s) ?? $s;
    $s = preg_replace('/(?<!\*)\*([^*]+)\*(?!\*)/', '<em>$1</em>', $s) ?? $s;

    return strtr($s, $placeholders);
}

/** Converts a Markdown document into semantic HTML. */
function renderMd(string $md): string
{
    $lines = explode("\n", str_replace("\r\n", "\n", $md));
    $out = [];
    $n = count($lines);

    for ($i = 0; $i < $n; ) {
        $raw = $lines[$i];
        $t = trim($raw);

        if ($t === '') {
            $i++;
            continue;
        }

        // Skip top-of-file language switcher line since the layout provides a dedicated switcher.
        if ($i === 0 && (str_starts_with($t, '**Languages:**') || str_starts_with($t, '**Bahasa:**'))) {
            $i++;
            continue;
        }

        // Fenced code blocks
        if (preg_match('/^```([a-zA-Z0-9_-]*)$/', $t, $m)) {
            $lang = $m[1] !== '' ? $m[1] : 'text';
            $i++;
            $codeLines = [];
            while ($i < $n && trim($lines[$i]) !== '```') {
                $codeLines[] = $lines[$i];
                $i++;
            }
            if ($i < $n) {
                $i++;
            }
            $code = esc(implode("\n", $codeLines));
            $out[] = '<div class="code-block"><div class="code-head"><span class="code-lang">' . esc($lang)
                . '</span><button type="button" class="copy-btn" data-copy>Copy</button></div>'
                . '<pre><code class="language-' . esc($lang) . '">' . $code . '</code></pre></div>';
            continue;
        }

        // Headings
        if (preg_match('/^(#{1,4})\s+(.+)$/', $t, $m)) {
            $lvl = strlen($m[1]);
            $id = slugify($m[2]);
            $out[] = "<h{$lvl} id=\"{$id}\">" . renderInline(esc($m[2])) . "</h{$lvl}>";
            $i++;
            continue;
        }

        // Horizontal rule
        if (preg_match('/^([-*_])\1{2,}$/', $t)) {
            $out[] = '<hr />';
            $i++;
            continue;
        }

        // Tables
        if (str_contains($t, '|') && $i + 1 < $n && preg_match('/^\|?[\s:\-|]+\|?$/', trim($lines[$i + 1])) && str_contains($lines[$i + 1], '---')) {
            $headers = array_map('trim', explode('|', trim($t, '| ')));
            $i += 2;
            $rows = [];
            while ($i < $n && trim($lines[$i]) !== '' && str_contains($lines[$i], '|')) {
                $rows[] = array_map('trim', explode('|', trim(trim($lines[$i]), '| ')));
                $i++;
            }
            $th = implode('', array_map(static fn (string $h): string => '<th>' . renderInline(esc($h)) . '</th>', $headers));
            $tb = implode('', array_map(static fn (array $r): string => '<tr>' . implode('', array_map(static fn (string $c): string => '<td>' . renderInline(esc($c)) . '</td>', $r)) . '</tr>', $rows));
            $out[] = "<div class=\"table-wrap\"><table><thead><tr>{$th}</tr></thead><tbody>{$tb}</tbody></table></div>";
            continue;
        }

        // Blockquotes
        if (str_starts_with($t, '> ')) {
            $bq = [];
            while ($i < $n && str_starts_with(trim($lines[$i]), '> ')) {
                $bq[] = renderInline(esc(substr(trim($lines[$i]), 2)));
                $i++;
            }
            $out[] = '<blockquote><p>' . implode('<br />', $bq) . '</p></blockquote>';
            continue;
        }

        // Unordered lists
        if (preg_match('/^[-*]\s+(.+)$/', $t)) {
            $items = [];
            while ($i < $n && preg_match('/^[-*]\s+(.+)$/', trim($lines[$i]), $m)) {
                $items[] = '<li>' . renderInline(esc($m[1])) . '</li>';
                $i++;
            }
            $out[] = '<ul>' . implode('', $items) . '</ul>';
            continue;
        }

        // Ordered lists
        if (preg_match('/^\d+\.\s+(.+)$/', $t)) {
            $items = [];
            while ($i < $n && preg_match('/^\d+\.\s+(.+)$/', trim($lines[$i]), $m)) {
                $items[] = '<li>' . renderInline(esc($m[1])) . '</li>';
                $i++;
            }
            $out[] = '<ol>' . implode('', $items) . '</ol>';
            continue;
        }

        // Paragraphs (merge consecutive plain lines)
        $para = [];
        while (
            $i < $n
            && trim($lines[$i]) !== ''
            && !preg_match('/^(#{1,4}\s|```|[-*]\s|\d+\.\s|>\s)/', trim($lines[$i]))
            && !(str_contains($lines[$i], '|') && $i + 1 < $n && str_contains($lines[$i + 1], '---'))
        ) {
            $para[] = renderInline(esc(trim($lines[$i])));
            $i++;
        }
        $out[] = '<p>' . implode(' ', $para) . '</p>';
    }

    return implode("\n", $out);
}

$docs = [
    ['slug' => 'getting-started', 'title' => 'Getting Started', 'title_id' => 'Memulai'],
    ['slug' => 'routing-and-rpc', 'title' => 'Routing & Zero-API RPC', 'title_id' => 'Routing & Zero-API RPC'],
    ['slug' => 'ui-and-offline', 'title' => 'UI, SSR & Offline', 'title_id' => 'UI, SSR & Offline'],
    ['slug' => 'batteries-backend', 'title' => 'Backend Batteries', 'title_id' => 'Baterai Backend'],
    ['slug' => 'security-and-longevity', 'title' => 'Security & Longevity', 'title_id' => 'Keamanan & Keberlanjutan'],
    ['slug' => 'plugins-and-extending', 'title' => 'Plugins & Extending', 'title_id' => 'Plugin & Ekstensi'],
    ['slug' => 'api-reference', 'title' => 'API Reference', 'title_id' => 'Referensi API'],
    ['slug' => 'deployment', 'title' => 'Deployment', 'title_id' => 'Deployment'],
    ['slug' => 'migration-guides', 'title' => 'Migration Guides', 'title_id' => 'Panduan Migrasi'],
    ['slug' => 'architecture', 'title' => 'Architecture', 'title_id' => 'Arsitektur'],
];

$ecosystem = [
    ['name' => 'DjongJS', 'url' => 'https://sahabatservice.github.io/DjongJS/', 'tagline' => 'Node.js 22+ & Signals'],
    ['name' => 'DjongPY', 'url' => 'https://sahabatservice.github.io/DjongPY/', 'tagline' => 'Python 3.11+ & ASGI 3.0'],
    ['name' => 'DjongPHP', 'url' => 'https://sahabatservice.github.io/DjongPHP/', 'tagline' => 'PHP 8.1+ & 0 Composer'],
    ['name' => 'DjongNET', 'url' => 'https://sahabatservice.github.io/DjongNET/', 'tagline' => '.NET 9 & 0 NuGet'],
    ['name' => 'DjongGO', 'url' => 'https://sahabatservice.github.io/DjongGO/', 'tagline' => 'Go & Single Binary'],
    ['name' => 'DjongRS', 'url' => 'https://sahabatservice.github.io/DjongRS/', 'tagline' => 'Rust & Pure std'],
];

/** Renders the sidebar Djong Ecosystem pill switcher. */
function renderEcosystemSwitcher(array $ecosystem, string $lang, string $currentName): string
{
    $suffix = $lang === 'id' ? 'id/' : '';
    $heading = $lang === 'id' ? 'Ekosistem Djong' : 'Djong Ecosystem';
    $pills = [];
    foreach ($ecosystem as $item) {
        $href = $item['url'] . $suffix;
        $isActive = $item['name'] === $currentName;
        if ($isActive) {
            $pills[] = '<a class="eco-pill active" href="' . esc($href) . '" aria-current="page">' . esc($item['name']) . '</a>';
        } else {
            $pills[] = '<a class="eco-pill" href="' . esc($href) . '" target="_blank" rel="noopener noreferrer">' . esc($item['name']) . '</a>';
        }
    }
    return '<div class="eco-switch"><div class="eco-label">' . esc($heading) . '</div><div class="eco-pills">' . implode('', $pills) . '</div></div>';
}

/** Renders the bottom 5-card Djong Ecosystem language grid. */
function renderEcosystemPromo(array $ecosystem, string $lang, string $currentName): string
{
    $suffix = $lang === 'id' ? 'id/' : '';
    $heading = $lang === 'id' ? 'Ekosistem Djong — Bahasa Lain' : 'Djong Ecosystem — Other Languages';
    $cards = [];
    foreach ($ecosystem as $item) {
        if ($item['name'] === $currentName) {
            continue;
        }
        $href = $item['url'] . $suffix;
        $cards[] = '<a class="eco-card" href="' . esc($href) . '" target="_blank" rel="noopener noreferrer">'
            . '<span class="eco-card-name">' . esc($item['name']) . '</span>'
            . '<span class="eco-card-tag">' . esc($item['tagline']) . '</span>'
            . '</a>';
    }
    return '<section class="eco-promo" aria-label="' . esc($heading) . '"><h2>' . esc($heading) . '</h2><div class="eco-grid">' . implode('', $cards) . '</div></section>';
}

rrmdir($out);
mkdir($out . '/id', 0777, true);
mkdir($out . '/assets', 0777, true);
copy($root . '/assets/djongphp-logo.svg', $out . '/assets/djongphp-logo.svg');
copy($root . '/assets/favicon.svg', $out . '/assets/favicon.svg');

$css = <<<'CSS'
:root{--bg:#0b1120;--panel:#0f172a;--border:#1e293b;--text:#e2e8f0;--muted:#94a3b8;--accent:#a78bfa;--accent-bg:rgba(167,139,250,0.12);--code:#131f33}
*{box-sizing:border-box}
body{margin:0;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:var(--bg);color:var(--text);line-height:1.65}
a{color:var(--accent);text-decoration:none}
a:hover{text-decoration:underline}
.layout{display:grid;grid-template-columns:260px 1fr;min-height:100vh}
.sidebar{background:var(--panel);border-right:1px solid var(--border);padding:24px 18px;position:sticky;top:0;height:100vh;overflow-y:auto}
.brand img{width:170px;display:block;margin-bottom:16px}
.lang-switch{display:flex;gap:8px;margin-bottom:20px;font-size:13px}
.lang-switch a,.lang-switch span{padding:4px 10px;border-radius:6px;border:1px solid var(--border)}
.lang-switch span.active{background:var(--accent-bg);border-color:var(--accent);color:var(--text);font-weight:600}
.nav{list-style:none;padding:0;margin:0;display:flex;flex-direction:column;gap:4px}
.nav a{display:block;padding:8px 10px;border-radius:6px;color:var(--muted);font-size:14px}
.nav a:hover{background:var(--code);color:var(--text);text-decoration:none}
.nav a.active{background:var(--accent-bg);color:var(--accent);font-weight:600}
.content{padding:36px 48px;max-width:960px;width:100%}
article h1{margin-top:0;font-size:2rem;border-bottom:1px solid var(--border);padding-bottom:12px}
article h2{margin-top:2rem;font-size:1.35rem}
article h3{margin-top:1.5rem;font-size:1.1rem}
article ul,article ol{padding-left:22px}
article li{margin:6px 0}
article blockquote{margin:16px 0;padding:10px 16px;border-left:3px solid var(--accent);background:var(--panel);border-radius:0 6px 6px 0}
code{background:var(--code);padding:2px 6px;border-radius:4px;font-family:ui-monospace,SFMono-Regular,Consolas,monospace;font-size:0.9em}
.code-block{margin:16px 0;border:1px solid var(--border);border-radius:8px;overflow:hidden;background:var(--code)}
.code-head{display:flex;justify-content:space-between;align-items:center;padding:6px 12px;background:var(--panel);border-bottom:1px solid var(--border);font-size:12px;color:var(--muted)}
.copy-btn{background:transparent;color:var(--text);border:1px solid var(--border);border-radius:4px;padding:3px 10px;font-size:12px;cursor:pointer}
.copy-btn:hover{border-color:var(--accent);color:var(--accent)}
.code-block pre{margin:0;padding:14px 16px;overflow-x:auto}
.code-block pre code{background:transparent;padding:0;font-size:0.88em;line-height:1.55}
.table-wrap{overflow-x:auto;margin:16px 0}
table{width:100%;border-collapse:collapse;font-size:0.94em}
th,td{padding:10px 12px;border:1px solid var(--border);text-align:left;vertical-align:top}
th{background:var(--panel)}
.pager{display:flex;justify-content:space-between;gap:16px;margin-top:40px;padding-top:20px;border-top:1px solid var(--border)}
.pager a{display:flex;flex-direction:column;padding:10px 14px;border:1px solid var(--border);border-radius:8px;min-width:180px;background:var(--panel)}
.pager a:hover{border-color:var(--accent);text-decoration:none}
.pager .label{font-size:12px;color:var(--muted)}
.pager .next{margin-left:auto;text-align:right}
.eco-switch{margin-top:20px;padding-top:16px;border-top:1px solid var(--border)}
.eco-label{font-size:11px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:var(--muted);margin-bottom:10px}
.eco-pills{display:flex;flex-wrap:wrap;gap:6px}
.eco-pill{display:inline-flex;align-items:center;padding:4px 9px;border-radius:999px;font-size:12px;font-weight:500;color:var(--muted);border:1px solid var(--border);background:var(--bg);text-decoration:none;transition:border-color .15s,color .15s,background .15s}
.eco-pill:hover{border-color:var(--accent);color:var(--text);text-decoration:none}
.eco-pill.active{background:var(--accent-bg);border-color:var(--accent);color:var(--accent);font-weight:600}
.eco-promo{margin-top:36px;padding-top:24px;border-top:1px solid var(--border)}
.eco-promo h2{margin:0 0 14px;font-size:1.1rem;color:var(--text)}
.eco-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px}
.eco-card{display:flex;flex-direction:column;gap:4px;padding:12px 14px;border:1px solid var(--border);border-radius:8px;background:var(--panel);text-decoration:none;transition:border-color .15s,background .15s}
.eco-card:hover{border-color:var(--accent);background:var(--code);text-decoration:none}
.eco-card-name{font-size:14px;font-weight:600;color:var(--accent)}
.eco-card-tag{font-size:12px;color:var(--muted);line-height:1.4}
@media (max-width:860px){.layout{grid-template-columns:1fr}.sidebar{position:static;height:auto;border-right:0;border-bottom:1px solid var(--border)}.content{padding:24px 18px}}
CSS;

$copyJs = <<<'JS'
document.querySelectorAll('[data-copy]').forEach(function (btn) {
  btn.addEventListener('click', function () {
    var code = btn.closest('.code-block').querySelector('pre code');
    if (!code) return;
    navigator.clipboard.writeText(code.textContent || '').then(function () {
      var prev = btn.textContent;
      btn.textContent = 'Copied';
      setTimeout(function () { btn.textContent = prev; }, 1400);
    });
  });
});
JS;

$total = count($docs);
foreach ($docs as $idx => $d) {
    $slug = $d['slug'];
    foreach ([
        ['en', $root . "/docs/{$slug}.md", $out . "/{$slug}.html", './', "./id/{$slug}.html"],
        ['id', $root . "/docs/id/{$slug}.md", $out . "/id/{$slug}.html", '../', "../{$slug}.html"],
    ] as [$lang, $src, $dst, $assetPrefix, $otherLangHref]) {
        if (!is_file($src)) {
            fwrite(STDERR, "[DjongPHP] Missing doc file: {$src}\n");
            exit(1);
        }
        $rawMd = (string) file_get_contents($src);
        $body = renderMd($rawMd);
        $title = $lang === 'id' ? $d['title_id'] : $d['title'];
        $fallbackDesc = $lang === 'id'
            ? "{$title} - Dokumentasi DjongPHP, framework PHP 8.1+ tanpa Composer."
            : "{$title} - DjongPHP zero-dependency PHP 8.1+ framework documentation.";
        $description = extractDescription($rawMd, $fallbackDesc);
        $pagePath = $lang === 'id' ? "id/{$slug}.html" : "{$slug}.html";
        $seoHead = buildSeoHead(
            $siteBase,
            $repoUrl,
            $title,
            $description,
            $lang,
            $pagePath,
            "{$slug}.html",
            "id/{$slug}.html"
        );

        $navItems = [];
        foreach ($docs as $navDoc) {
            $navTitle = $lang === 'id' ? $navDoc['title_id'] : $navDoc['title'];
            $activeClass = $navDoc['slug'] === $slug ? ' class="active"' : '';
            $navItems[] = '<li><a href="' . esc($navDoc['slug'] . '.html') . '"' . $activeClass . '>' . esc($navTitle) . '</a></li>';
        }
        $playgroundHref = $lang === 'id' ? '../playground.html' : './playground.html';
        $navItems[] = '<li><a href="' . esc($playgroundHref) . '">Live Playground</a></li>';
        $navHtml = '<ul class="nav">' . implode('', $navItems) . '</ul>';

        $langSwitchHtml = $lang === 'en'
            ? '<div class="lang-switch"><span class="active">EN</span><a href="' . esc($otherLangHref) . '">ID</a><a href="./playground.html">Playground</a></div>'
            : '<div class="lang-switch"><a href="' . esc($otherLangHref) . '">EN</a><span class="active">ID</span><a href="../playground.html">Playground</a></div>';

        $pagerParts = [];
        if ($idx > 0) {
            $prevDoc = $docs[$idx - 1];
            $prevLabel = $lang === 'id' ? 'Sebelumnya' : 'Previous';
            $prevTitle = $lang === 'id' ? $prevDoc['title_id'] : $prevDoc['title'];
            $pagerParts[] = '<a class="prev" href="' . esc($prevDoc['slug'] . '.html') . '"><span class="label">' . $prevLabel . '</span><strong>' . esc($prevTitle) . '</strong></a>';
        }
        if ($idx + 1 < $total) {
            $nextDoc = $docs[$idx + 1];
            $nextLabel = $lang === 'id' ? 'Berikutnya' : 'Next';
            $nextTitle = $lang === 'id' ? $nextDoc['title_id'] : $nextDoc['title'];
            $pagerParts[] = '<a class="next" href="' . esc($nextDoc['slug'] . '.html') . '"><span class="label">' . $nextLabel . '</span><strong>' . esc($nextTitle) . '</strong></a>';
        }
        $pagerHtml = '<nav class="pager" aria-label="Pagination">' . implode('', $pagerParts) . '</nav>';
        $ecoSwitchHtml = renderEcosystemSwitcher($ecosystem, $lang, 'DjongPHP');
        $ecoPromoHtml = renderEcosystemPromo($ecosystem, $lang, 'DjongPHP');

        $html = "<!doctype html>\n<html lang=\"{$lang}\">\n<head>\n"
            . "  <meta charset=\"utf-8\" />\n"
            . "  <meta name=\"viewport\" content=\"width=device-width, initial-scale=1\" />\n"
            . "  <link rel=\"icon\" type=\"image/svg+xml\" href=\"{$assetPrefix}assets/favicon.svg\" />\n"
            . "  <title>" . esc($title) . " - DjongPHP</title>\n"
            . $seoHead
            . "  <style>{$css}</style>\n"
            . "</head>\n<body>\n"
            . "<div class=\"layout\">\n"
            . "  <aside class=\"sidebar\">\n"
            . "    <a class=\"brand\" href=\"getting-started.html\"><img src=\"{$assetPrefix}assets/djongphp-logo.svg\" alt=\"DjongPHP\" /></a>\n"
            . "    {$langSwitchHtml}\n"
            . "    {$navHtml}\n"
            . "    {$ecoSwitchHtml}\n"
            . "  </aside>\n"
            . "  <main class=\"content\">\n"
            . "    <article>{$body}</article>\n"
            . "    {$pagerHtml}\n"
            . "    {$ecoPromoHtml}\n"
            . "  </main>\n"
            . "</div>\n"
            . "<script>{$copyJs}</script>\n"
            . "</body>\n</html>\n";

        file_put_contents($dst, $html);
    }
}

// Generate interactive browser-side Reactive Signals & Zero-API RPC Playground
$pgNavItems = [];
foreach ($docs as $navDoc) {
    $pgNavItems[] = '<li><a href="' . esc($navDoc['slug'] . '.html') . '">' . esc($navDoc['title']) . '</a></li>';
}
$pgNavItems[] = '<li><a href="./playground.html" class="active">Live Playground</a></li>';
$pgNavHtml = '<ul class="nav">' . implode('', $pgNavItems) . '</ul>';
$pgEcoSwitchHtml = renderEcosystemSwitcher($ecosystem, 'en', 'DjongPHP');

$playgroundExtraCss = <<<'CSS'
.pg-grid{display:grid;grid-template-columns:1fr 1fr;gap:18px;margin-top:20px}
.pg-card{background:var(--panel);border:1px solid var(--border);border-radius:10px;padding:18px}
.pg-card h2{margin:0 0 12px;font-size:1.1rem;color:var(--accent)}
.pg-row{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin:10px 0}
.pg-btn{background:var(--code);color:var(--text);border:1px solid var(--border);border-radius:6px;padding:7px 14px;cursor:pointer;font-size:0.9rem}
.pg-btn:hover{border-color:var(--accent);color:var(--accent)}
.pg-btn.primary{background:var(--accent-bg);border-color:var(--accent);color:var(--accent);font-weight:600}
.pg-stat{display:inline-block;padding:6px 12px;border-radius:6px;background:var(--code);border:1px solid var(--border);font-family:ui-monospace,SFMono-Regular,Consolas,monospace;font-size:0.9rem}
.pg-editor{width:100%;min-height:210px;background:var(--code);color:var(--text);border:1px solid var(--border);border-radius:8px;padding:12px;font-family:ui-monospace,SFMono-Regular,Consolas,monospace;font-size:0.88rem;line-height:1.5;resize:vertical}
.pg-console{margin:12px 0 0;min-height:120px;max-height:260px;overflow:auto;background:#080e1c;border:1px solid var(--border);border-radius:8px;padding:12px;font-family:ui-monospace,SFMono-Regular,Consolas,monospace;font-size:0.85rem;white-space:pre-wrap}
@media (max-width:860px){.pg-grid{grid-template-columns:1fr}}
CSS;

$playgroundJs = <<<'JS'
(function () {
  'use strict';
  var activeEffect = null;
  function signal(initialValue) {
    var value = initialValue;
    var subs = new Set();
    return {
      get value() {
        if (activeEffect) subs.add(activeEffect);
        return value;
      },
      set value(next) {
        if (Object.is(value, next)) return;
        value = next;
        Array.from(subs).forEach(function (fn) { fn(); });
      },
      peek: function () { return value; },
      subscribe: function (fn) {
        subs.add(fn);
        return function () { subs.delete(fn); };
      }
    };
  }
  function effect(fn) {
    var disposed = false;
    function run() {
      if (disposed) return;
      var prev = activeEffect;
      activeEffect = run;
      try { fn(); } finally { activeEffect = prev; }
    }
    run();
    return function dispose() { disposed = true; };
  }
  function computed(fn) {
    var out = signal(undefined);
    effect(function () { out.value = fn(); });
    return {
      get value() { return out.value; },
      peek: function () { return out.peek(); },
      subscribe: function (listener) { return out.subscribe(listener); }
    };
  }

  // Offline mock RPC actions so the static GitHub Pages playground works without a PHP server
  var mockActions = {
    'math.add': function (input) {
      var a = Number(input && input.a || 0);
      var b = Number(input && input.b || 0);
      return { sum: a + b };
    },
    'greet': function (input) {
      var name = (input && input.name) ? String(input.name) : 'World';
      return { message: 'Hello from DjongPHP, ' + name + '!' };
    }
  };

  async function call(action, input) {
    if (Object.prototype.hasOwnProperty.call(mockActions, action)) {
      return mockActions[action](input || {});
    }
    throw new Error('Unknown mock RPC action: ' + action);
  }

  window.Djong = { signal: signal, computed: computed, effect: effect, call: call };

  // Interactive reactive counter demo
  var count = signal(1);
  var doubled = computed(function () { return count.value * 2; });
  var countEl = document.getElementById('pg-count');
  var doubledEl = document.getElementById('pg-doubled');
  var logEl = document.getElementById('pg-signal-log');
  var logLines = [];

  effect(function () {
    countEl.textContent = String(count.value);
    doubledEl.textContent = String(doubled.value);
    logLines.push('effect -> count=' + count.value + ', doubled=' + doubled.value);
    if (logLines.length > 8) logLines.shift();
    logEl.textContent = logLines.join('\n');
  });

  document.getElementById('pg-inc').addEventListener('click', function () { count.value += 1; });
  document.getElementById('pg-dec').addEventListener('click', function () { count.value -= 1; });
  document.getElementById('pg-reset').addEventListener('click', function () { count.value = 0; });

  // Sandbox runner
  var presets = {
    signals: [
      'const price = Djong.signal(25);',
      'const qty = Djong.signal(3);',
      'const total = Djong.computed(() => price.value * qty.value);',
      'const stop = Djong.effect(() => log("Total =", total.value));',
      'qty.value = 5;',
      'price.value = 30;',
      'stop();'
    ].join('\n'),
    rpc: [
      'const res = await Djong.call("math.add", { a: 17, b: 25 });',
      'log("math.add =>", JSON.stringify(res));',
      'const hi = await Djong.call("greet", { name: "Developer" });',
      'log("greet =>", JSON.stringify(hi));'
    ].join('\n')
  };

  var editor = document.getElementById('pg-editor');
  var out = document.getElementById('pg-console');
  editor.value = presets.signals;

  document.getElementById('pg-preset-signals').addEventListener('click', function () { editor.value = presets.signals; });
  document.getElementById('pg-preset-rpc').addEventListener('click', function () { editor.value = presets.rpc; });

  document.getElementById('pg-run').addEventListener('click', async function () {
    var lines = [];
    var log = function () {
      lines.push(Array.prototype.slice.call(arguments).map(function (v) {
        return typeof v === 'string' ? v : JSON.stringify(v);
      }).join(' '));
      out.textContent = lines.join('\n');
    };
    out.textContent = 'Running...';
    try {
      var AsyncFn = Object.getPrototypeOf(async function () {}).constructor;
      var fn = new AsyncFn('Djong', 'log', editor.value);
      await fn(window.Djong, log);
      if (lines.length === 0) out.textContent = '(completed with no output)';
    } catch (err) {
      out.textContent = 'Error: ' + (err && err.message ? err.message : String(err));
    }
  });
})();
JS;

$pgSeoHead = buildSeoHead(
    $siteBase,
    $repoUrl,
    'Live Playground',
    'Interactive DjongPHP browser playground for zero-dependency reactive Signals and Zero-API RPC.',
    'en',
    'playground.html',
    'playground.html',
    'id/getting-started.html'
);

$playgroundHtml = "<!doctype html>\n<html lang=\"en\">\n<head>\n"
    . "  <meta charset=\"utf-8\" />\n"
    . "  <meta name=\"viewport\" content=\"width=device-width, initial-scale=1\" />\n"
    . "  <link rel=\"icon\" type=\"image/svg+xml\" href=\"./assets/favicon.svg\" />\n"
    . "  <title>Live Playground - DjongPHP</title>\n"
    . $pgSeoHead
    . "  <style>{$css}\n{$playgroundExtraCss}</style>\n"
    . "</head>\n<body>\n"
    . "<div class=\"layout\">\n"
    . "  <aside class=\"sidebar\">\n"
    . "    <a class=\"brand\" href=\"getting-started.html\"><img src=\"./assets/djongphp-logo.svg\" alt=\"DjongPHP\" /></a>\n"
    . "    <div class=\"lang-switch\"><a href=\"./getting-started.html\">EN</a><a href=\"./id/getting-started.html\">ID</a><span class=\"active\">Playground</span></div>\n"
    . "    {$pgNavHtml}\n"
    . "    {$pgEcoSwitchHtml}\n"
    . "  </aside>\n"
    . "  <main class=\"content\">\n"
    . "    <article>\n"
    . "      <h1>DjongPHP Live Playground</h1>\n"
    . "      <p>Experiment with DjongPHP's zero-dependency reactive Signals (<code>signal</code>, <code>computed</code>, <code>effect</code>) and Zero-API RPC client (<code>call</code>) directly in the browser.</p>\n"
    . "      <div class=\"pg-grid\">\n"
    . "        <section class=\"pg-card\">\n"
    . "          <h2>Reactive Signals Demo</h2>\n"
    . "          <div class=\"pg-row\">\n"
    . "            <span class=\"pg-stat\">count: <strong id=\"pg-count\">1</strong></span>\n"
    . "            <span class=\"pg-stat\">doubled: <strong id=\"pg-doubled\">2</strong></span>\n"
    . "          </div>\n"
    . "          <div class=\"pg-row\">\n"
    . "            <button type=\"button\" class=\"pg-btn primary\" id=\"pg-inc\">+1</button>\n"
    . "            <button type=\"button\" class=\"pg-btn\" id=\"pg-dec\">-1</button>\n"
    . "            <button type=\"button\" class=\"pg-btn\" id=\"pg-reset\">Reset</button>\n"
    . "          </div>\n"
    . "          <pre class=\"pg-console\" id=\"pg-signal-log\"></pre>\n"
    . "        </section>\n"
    . "        <section class=\"pg-card\">\n"
    . "          <h2>Interactive Signals &amp; RPC Sandbox</h2>\n"
    . "          <div class=\"pg-row\">\n"
    . "            <button type=\"button\" class=\"pg-btn\" id=\"pg-preset-signals\">Preset: Signals</button>\n"
    . "            <button type=\"button\" class=\"pg-btn\" id=\"pg-preset-rpc\">Preset: Zero-API RPC</button>\n"
    . "            <button type=\"button\" class=\"pg-btn primary\" id=\"pg-run\">Run Code</button>\n"
    . "          </div>\n"
    . "          <textarea class=\"pg-editor\" id=\"pg-editor\" spellcheck=\"false\" aria-label=\"Playground JavaScript editor\"></textarea>\n"
    . "          <pre class=\"pg-console\" id=\"pg-console\">Click &quot;Run Code&quot; to execute.</pre>\n"
    . "        </section>\n"
    . "      </div>\n"
    . "    </article>\n"
    . "  </main>\n"
    . "</div>\n"
    . "<script>{$playgroundJs}</script>\n"
    . "</body>\n</html>\n";

file_put_contents($out . '/playground.html', $playgroundHtml);

copy($out . '/getting-started.html', $out . '/index.html');
copy($out . '/id/getting-started.html', $out . '/id/index.html');

// Emit GEO / SEO discovery artifacts: robots.txt, sitemap.xml, llms.txt
$robotsTxt = implode("\n", [
    'User-agent: *',
    'Allow: /',
    '',
    'User-agent: GPTBot',
    'Allow: /',
    '',
    'User-agent: OAI-SearchBot',
    'Allow: /',
    '',
    'User-agent: ClaudeBot',
    'Allow: /',
    '',
    'User-agent: PerplexityBot',
    'Allow: /',
    '',
    'User-agent: Google-Extended',
    'Allow: /',
    '',
    "Sitemap: {$siteBase}/sitemap.xml",
    '',
]);
file_put_contents($out . '/robots.txt', $robotsTxt);

$sitemapUrls = [$siteBase . '/', $siteBase . '/id/'];
foreach ($docs as $d) {
    $sitemapUrls[] = $siteBase . '/' . $d['slug'] . '.html';
}
foreach ($docs as $d) {
    $sitemapUrls[] = $siteBase . '/id/' . $d['slug'] . '.html';
}
$sitemapUrls[] = $siteBase . '/playground.html';
$sitemapLines = [
    '<?xml version="1.0" encoding="UTF-8"?>',
    '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
];
foreach ($sitemapUrls as $u) {
    $sitemapLines[] = '  <url><loc>' . esc($u) . '</loc></url>';
}
$sitemapLines[] = '</urlset>';
$sitemapLines[] = '';
file_put_contents($out . '/sitemap.xml', implode("\n", $sitemapLines));

$llmsLines = [
    '# DjongPHP',
    '',
    '> Zero-dependency PHP 8.1+ full-stack framework with 0 Composer packages, Zero-API RPC, SSR, reactive Signals, offline-first support, and 20-year longevity architecture.',
    '',
    '- Dependencies: 0 Composer / third-party packages (pure PHP 8.1+ standard library)',
    "- Website: {$siteBase}/",
    "- Repository: {$repoUrl}",
    '- Ecosystem Hub: https://sahabatservice.github.io/',
    '',
    '## Core Capabilities',
    '',
    '- Pure PHP 8.1+ HTTP router and full-stack runtime with zero Composer dependencies',
    '- Zero-API RPC for calling server actions cleanly from the client',
    '- Server-Side Rendering (SSR), reactive Signals UI, and offline-first support',
    '- Built-in backend batteries: PDO/SQLite, authentication, sessions, validation, and security headers',
    '- Plugin system and 20-year longevity architecture',
    '',
    '## Documentation (English)',
    '',
];
foreach ($docs as $d) {
    $llmsLines[] = '- [' . $d['title'] . '](' . $siteBase . '/' . $d['slug'] . '.html)';
}
$llmsLines[] = '- [Live Playground](' . $siteBase . '/playground.html)';
$llmsLines[] = '';
$llmsLines[] = '## Documentation (Bahasa Indonesia)';
$llmsLines[] = '';
foreach ($docs as $d) {
    $llmsLines[] = '- [' . $d['title_id'] . '](' . $siteBase . '/id/' . $d['slug'] . '.html)';
}
$llmsLines[] = '';
$llmsLines[] = '## Djong Ecosystem';
$llmsLines[] = '';
$llmsLines[] = '- [Djong Ecosystem Hub](https://sahabatservice.github.io/)';
foreach ($ecosystem as $item) {
    $llmsLines[] = '- [' . $item['name'] . '](' . $item['url'] . '): ' . $item['tagline'];
}
$llmsLines[] = '';
file_put_contents($out . '/llms.txt', implode("\n", $llmsLines));

echo "[DjongPHP] Static GitHub Pages site built in {$out} (" . ($total * 2 + 1) . " pages)\n";
