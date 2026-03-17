<?php
/**
 * Checker.php
 * Runs all mandatory parameter checks against a client website.
 *
 * Each check() method returns:
 *   [ 'pass' => bool, 'detail' => string, 'log' => string ]
 */

declare(strict_types=1);

require_once __DIR__ . '/env.php';

class Checker
{
    private string $url;
    private string $html        = '';
    private ?DOMDocument $dom   = null;
    private ?DOMXPath    $xpath = null;
    private string $pageSpeedApiKey;

    /* Social-media domains to detect */
    private const SOCIAL_DOMAINS = [
        'facebook.com', 'fb.com',
        'twitter.com', 'x.com',
        'instagram.com',
        'linkedin.com',
        'youtube.com', 'youtu.be',
        'pinterest.com',
        'tiktok.com',
        'whatsapp.com',
        'threads.net',
    ];

    /* Keywords that signal a testimonial section */
    private const TESTIMONIAL_KW = [
        'testimonial', 'review', 'what our client', 'what our patient',
        'client say', 'patient say', 'what people say', 'feedback',
        'happy client', 'happy patient', 'our client', 'success stor',
        'rating', 'word of mouth',
    ];

    /* Keywords that signal a blog section on the home page */
    private const BLOG_KW = [
        'blog', 'article', 'latest post', 'recent post', 'news',
        'insight', 'our blog', 'from the blog',
    ];

    /* Keywords for "quick links" in a footer nav */
    private const QUICKLINK_KW = [
        'quick link', 'quicklink', 'quick nav', 'useful link',
        'important link', 'footer link', 'footer nav', 'footer menu',
    ];

    /* Header/nav keywords for a Service page link */
    private const SERVICE_KW = [
        'service', 'services', 'treatment', 'treatments',
        'what we do', 'our service', 'procedure',
    ];

    /* ------------------------------------------------------------------ */

    /**
     * @param string $url             Target URL.
     * @param string $pageSpeedApiKey Override key (leave blank to use .env).
     */
    public function __construct(string $url, string $pageSpeedApiKey = '')
    {
        $this->url             = rtrim($url, '/') . '/';
        $this->pageSpeedApiKey = $pageSpeedApiKey !== ''
            ? $pageSpeedApiKey
            : (string) env('PAGESPEED_KEY', '');
        $this->fetchHtml();
    }

    /* ------------------------------------------------------------------ */
    /*  1.  Website Speed  (Column E)                                       */
    /* ------------------------------------------------------------------ */

    public function checkWebsiteSpeed(): array
    {
        if (!$this->pageSpeedApiKey) {
            return $this->result(false, 'No PageSpeed API key configured.', '[WARN] Speed check skipped — no API key.');
        }

        $scores  = [];
        $details = [];

        foreach (['mobile', 'desktop'] as $strategy) {
            $apiUrl = sprintf(
                'https://www.googleapis.com/pagespeedonline/v5/runPagespeed?url=%s&strategy=%s&key=%s',
                urlencode($this->url), $strategy, urlencode($this->pageSpeedApiKey)
            );
            $resp  = $this->httpGet($apiUrl, 20);
            $data  = json_decode($resp, true);
            $score = isset($data['lighthouseResult']['categories']['performance']['score'])
                ? (int) round($data['lighthouseResult']['categories']['performance']['score'] * 100)
                : null;

            if ($score !== null) {
                $scores[]  = $score;
                $details[] = ucfirst($strategy) . ": $score";
            } else {
                $details[] = ucfirst($strategy) . ': N/A';
            }
        }

        $pass   = !empty($scores) && min($scores) >= 70;
        $detail = implode(' | ', $details);
        $log    = '[' . ($pass ? 'OK' : 'WARN') . "] Website Speed — $detail";

        return $this->result($pass, $detail, $log);
    }

    /* ------------------------------------------------------------------ */
    /*  2.  Footer Quick Links  (Column F)                                  */
    /* ------------------------------------------------------------------ */

    public function checkFooterQuicklinks(): array
    {
        $footer = $this->getFooterHtml();

        if (!$footer) {
            return $this->result(false, 'No <footer> element found on page.', '[WARN] Footer element not found.');
        }

        $footerText = strtolower($footer);

        foreach (self::QUICKLINK_KW as $kw) {
            if (str_contains($footerText, $kw)) {
                return $this->result(true, "Found '$kw' section in footer.", "[OK] Footer quicklinks — '$kw' detected.");
            }
        }

        // Fallback: footer has a nav element with multiple links (≥ 4)
        $footerDom = $this->parseDomFragment($footer);
        if ($footerDom) {
            $xp    = new DOMXPath($footerDom);
            $links = $xp->query('//footer//a | //div[contains(@class,"footer")]//a | //section[contains(@class,"footer")]//a');
            if ($links && $links->length >= 4) {
                $linkList = [];
                foreach ($links as $link) {
                    $linkList[] = trim($link->textContent);
                }
                $detail = "Footer has {$links->length} links (no explicit 'quick links' heading).\n\nLinks: " . implode("\n\n", $linkList);
                return $this->result(true, $detail, '[OK] Footer quicklinks — enough footer links found.');
            }
        }

        return $this->result(false, 'No quicklinks section detected in footer. Keywords searched: ' . implode(', ', self::QUICKLINK_KW), '[WARN] Footer quicklinks — not found.');
    }

    /* ------------------------------------------------------------------ */
    /*  3.  Favicon & Site Name in Title  (Column G)                        */
    /* ------------------------------------------------------------------ */

    public function checkFaviconAndSiteName(): array
    {
        $issues = [];

        // Favicon
        $hasFavicon = false;
        if ($this->xpath) {
            $favNodes   = $this->xpath->query('//link[contains(translate(@rel,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz"),"icon")]');
            $hasFavicon = $favNodes && $favNodes->length > 0;
        }
        if (!$hasFavicon) {
            $parsed     = parse_url($this->url);
            $faviconUrl = ($parsed['scheme'] ?? 'https') . '://' . ($parsed['host'] ?? '') . '/favicon.ico';
            $hasFavicon = $this->headRequestOk($faviconUrl);
        }
        if (!$hasFavicon) $issues[] = 'Favicon missing';

        // Site name in <title>
        $title = '';
        if ($this->xpath) {
            $titleNode = $this->xpath->query('//title');
            if ($titleNode && $titleNode->length > 0) {
                $title = trim($titleNode->item(0)->textContent);
            }
        }
        $hasTitle = strlen($title) > 3;
        if (!$hasTitle) $issues[] = 'Site title missing or too short';

        $pass   = $hasFavicon && $hasTitle;
        $detail = $pass
            ? "Favicon: ✔ | Title: \"$title\""
            : implode('; ', $issues) . ($title ? " | Title found: \"$title\"" : '');
        $log    = '[' . ($pass ? 'OK' : 'WARN') . "] Favicon & Site Name — $detail";

        return $this->result($pass, $detail, $log);
    }

    /* ------------------------------------------------------------------ */
    /*  4.  Testimonials on Home Page  (Column H)                           */
    /* ------------------------------------------------------------------ */

    public function checkTestimonials(): array
    {
        $bodyText = strtolower($this->getBodyText());

        foreach (self::TESTIMONIAL_KW as $kw) {
            if (str_contains($bodyText, $kw)) {
                return $this->result(true, "Found testimonial indicator: '$kw'", "[OK] Testimonials — '$kw' found on homepage.");
            }
        }

        if (str_contains(strtolower($this->html), '"review"') || str_contains(strtolower($this->html), 'itemtype="https://schema.org/review"')) {
            return $this->result(true, 'Schema.org Review markup found.', '[OK] Testimonials — Schema.org review markup detected.');
        }

        return $this->result(false, 'No testimonial/review section detected. Keywords checked: ' . implode(', ', self::TESTIMONIAL_KW), '[WARN] Testimonials — not found on homepage.');
    }

    /* ------------------------------------------------------------------ */
    /*  5.  Service Page Link in Header/Nav  (Column I)                     */
    /* ------------------------------------------------------------------ */

    public function checkServicePageInHeader(): array
    {
        if (!$this->xpath) {
            return $this->result(false, 'Could not parse page.', '[WARN] Service page check — DOM unavailable.');
        }

        $navNodes = $this->xpath->query(
            '//header//a | //nav//a | //*[contains(@class,"menu")]//a | //*[contains(@class,"navbar")]//a | //*[contains(@id,"menu")]//a | //*[contains(@id,"nav")]//a'
        );

        if ($navNodes) {
            foreach ($navNodes as $node) {
                $text = strtolower(trim($node->textContent));
                $href = strtolower($node->getAttribute('href'));
                foreach (self::SERVICE_KW as $kw) {
                    if (str_contains($text, $kw) || str_contains($href, $kw)) {
                        return $this->result(true, 'Service link found in header/nav: "' . trim($node->textContent) . '"', "[OK] Service page in header — '$kw' link found.");
                    }
                }
            }
        }

        return $this->result(false, 'No "Services" link found in page header/navigation. Keywords checked: ' . implode(', ', self::SERVICE_KW), '[WARN] Service page — not found in header nav.');
    }

    /* ------------------------------------------------------------------ */
    /*  6.  Blog Section on Home Page  (Column J)                           */
    /* ------------------------------------------------------------------ */

    public function checkBlogSection(): array
    {
        $bodyText = strtolower($this->getBodyText());
        $htmlLow  = strtolower($this->html);

        foreach (self::BLOG_KW as $kw) {
            if (str_contains($bodyText, $kw) || preg_match('/(?:class|id)=["\'][^"\']*' . preg_quote($kw, '/') . '[^"\']*["\']/', $htmlLow)) {
                return $this->result(true, "Blog indicator '$kw' found on homepage.", "[OK] Blog section — '$kw' found on homepage.");
            }
        }

        return $this->result(false, 'No blog/articles/news section found. Keywords: ' . implode(', ', self::BLOG_KW), '[WARN] Blog section — not found on homepage.');
    }

    /* ------------------------------------------------------------------ */
    /*  7.  Images — alt, webp, resolution, compressed, area  (Column K)   */
    /* ------------------------------------------------------------------ */

    public function checkImages(): array
    {
        if (!$this->xpath) {
            return $this->result(false, 'DOM unavailable.', '[WARN] Image check — DOM unavailable.');
        }

        $images = $this->xpath->query('//img');
        $total  = $images ? $images->length : 0;

        if ($total === 0) {
            return $this->result(false, 'No images found on page.', '[WARN] Images — no <img> tags found.');
        }

        $issues        = [];
        $noAlt         = 0;
        $noWidthHeight = 0;
        $nonWebp       = 0;
        $lazyCount     = 0;
        $checked       = min($total, 30);

        foreach ($images as $idx => $img) {
            if ($idx >= $checked) break;

            $src    = $img->getAttribute('src');
            $alt    = $img->getAttribute('alt');
            $width  = $img->getAttribute('width');
            $height = $img->getAttribute('height');

            if ($alt === '' && !str_contains(strtolower($src), 'icon') && !str_contains(strtolower($src), 'logo')) {
                $noAlt++;
            }
            if (!$width || !$height) {
                $noWidthHeight++;
            }
            $srcLow = strtolower($src);
            if (!str_contains($srcLow, '.webp') && !str_contains($srcLow, 'webp')) {
                $srcset = strtolower($img->getAttribute('srcset'));
                if (!str_contains($srcset, '.webp')) $nonWebp++;
            }
            if ($img->getAttribute('loading') === 'lazy' || str_contains(strtolower($img->getAttribute('class')), 'lazy')) {
                $lazyCount++;
            }
        }

        if ($noAlt > 0)         $issues[] = "$noAlt/$checked images missing alt tags\n\n";
        if ($noWidthHeight > 0) $issues[] = "$noWidthHeight/$checked images missing width/height\n\n";
        if ($nonWebp > 0)       $issues[] = "$nonWebp/$checked images not in WebP format\n\n";
        if ($lazyCount === 0)   $issues[] = "No lazy-loading detected (performance concern)\n\n";

        $pass   = empty($issues);
        $detail = $pass
            ? "All $checked checked images pass (alt ✔ | webp ✔ | dimensions ✔)"
            : implode('; ', $issues) . "[total: $total images, checked: $checked]";
        $log    = '[' . ($pass ? 'OK' : 'WARN') . "] Images — $detail";

        return $this->result($pass, $detail, $log);
    }

    /* ------------------------------------------------------------------ */
    /*  8.  Social Media Links  (Column L)                                  */
    /* ------------------------------------------------------------------ */

    public function checkSocialMedia(): array
    {
        if (!$this->xpath) {
            return $this->result(false, 'DOM unavailable.', '[WARN] Social media — DOM unavailable.');
        }

        $links = $this->xpath->query('//a[@href]');
        $found = [];

        if ($links) {
            foreach ($links as $link) {
                $href = strtolower($link->getAttribute('href'));
                foreach (self::SOCIAL_DOMAINS as $domain) {
                    if (str_contains($href, $domain) && !in_array($domain, $found, true)) {
                        $found[] = $domain;
                    }
                }
            }
        }

        $pass   = count($found) >= 1;
        $detail = $pass
            ? 'Social profiles found: ' . implode(', ', $found)
            : 'No social media links found. Checked: ' . implode(', ', self::SOCIAL_DOMAINS);
        $log    = '[' . ($pass ? 'OK' : 'WARN') . "] Social Media — $detail";

        return $this->result($pass, $detail, $log);
    }

    /* ------------------------------------------------------------------ */
    /*  9.  Mobile Responsive  (Column M)                                   */
    /* ------------------------------------------------------------------ */

    public function checkMobileResponsive(): array
    {
        $issues = [];

        $hasViewport = false;
        if ($this->xpath) {
            $viewportNodes = $this->xpath->query('//meta[@name="viewport"]');
            if ($viewportNodes && $viewportNodes->length > 0) {
                $content     = $viewportNodes->item(0)->getAttribute('content');
                $hasViewport = str_contains(strtolower($content), 'width=device-width');
            }
        }
        if (!$hasViewport) $issues[] = 'Missing <meta name="viewport" content="width=device-width..."> tag';

        $mobileScore = null;
        if ($this->pageSpeedApiKey) {
            $apiUrl = sprintf(
                'https://www.googleapis.com/pagespeedonline/v5/runPagespeed?url=%s&strategy=mobile&key=%s&category=performance',
                urlencode($this->url), urlencode($this->pageSpeedApiKey)
            );
            $resp  = $this->httpGet($apiUrl, 20);
            $data  = json_decode($resp, true);

            $mobileScore = isset($data['lighthouseResult']['categories']['performance']['score'])
                ? (int) round($data['lighthouseResult']['categories']['performance']['score'] * 100)
                : null;

            $mobileFriendly = $data['lighthouseResult']['audits']['viewport']['score'] ?? null;
            if ($mobileFriendly !== null && $mobileFriendly < 1) {
                $issues[] = "Lighthouse viewport audit failed (score: $mobileFriendly)";
            }
        }

        $hasMediaQuery = preg_match('/@media\s*\(/', $this->html)
            || str_contains(strtolower($this->html), 'max-width')
            || str_contains(strtolower($this->html), 'min-width');
        if (!$hasMediaQuery) $issues[] = 'No CSS media queries detected in page source';

        $pass   = empty($issues);
        $detail = ($mobileScore !== null ? "Mobile PageSpeed: $mobileScore | " : '') .
                  ($pass ? 'Viewport ✔ | Media queries ✔' : implode('; ', $issues));
        $log    = '[' . ($pass ? 'OK' : 'WARN') . "] Mobile Responsive — $detail";

        return $this->result($pass, $detail, $log);
    }

    /* ------------------------------------------------------------------ */
    /*  10. Address in Footer  (Column N)                                   */
    /* ------------------------------------------------------------------ */

    public function checkAddressInFooter(): array
    {
        $footer = $this->getFooterHtml();
        if (!$footer) {
            return $this->result(false, 'No <footer> element found.', '[WARN] Address in footer — no footer element.');
        }

        $footerText = strtolower(strip_tags($footer));

        if ($this->xpath) {
            $addrTags = $this->xpath->query('//footer//address | //*[contains(@class,"footer")]//address');
            if ($addrTags && $addrTags->length > 0) {
                $addrText = trim($addrTags->item(0)->textContent);
                return $this->result(true, '<address> tag found in footer: "' . substr($addrText, 0, 80) . '"', '[OK] Address — <address> tag found in footer.');
            }
        }

        $addressPatterns = [
            '/\d{1,5}[\s,]+[a-zA-Z\s]+(?:street|st|road|rd|avenue|ave|lane|ln|nagar|marg|colony|sector|block|plot)/i',
            '/pin[\s\-:]*\d{6}/i',
            '/\b\d{6}\b/',
            '/\b\d{5}(?:-\d{4})?\b/',
            '/(?:new delhi|mumbai|bangalore|chennai|hyderabad|kolkata|pune|ahmedabad|jaipur)/i',
            '/(?:address|location|find us|visit us|our office|clinic address)/i',
        ];

        foreach ($addressPatterns as $pattern) {
            if (preg_match($pattern, $footerText)) {
                return $this->result(true, 'Address pattern matched in footer content.', '[OK] Address — address pattern found in footer.');
            }
        }

        return $this->result(false, 'No address detected in footer.', '[WARN] Address — not found in footer.');
    }

    /* ------------------------------------------------------------------ */
    /*  11. No External Links in Footer (or nofollow)  (Column O)          */
    /* ------------------------------------------------------------------ */

    public function checkNoExternalLinksInFooter(): array
    {
        $footer = $this->getFooterHtml();
        if (!$footer) {
            return $this->result(false, 'No footer element found.', '[WARN] External links — no footer element to check.');
        }

        $parsedBase = parse_url($this->url);
        $baseDomain = $this->getRootDomain($parsedBase['host'] ?? '');
        $footerDom  = $this->parseDomFragment($footer);

        if (!$footerDom) {
            return $this->result(false, 'Could not parse footer DOM.', '[WARN] External links — footer DOM parse failed.');
        }

        $xp          = new DOMXPath($footerDom);
        $links       = $xp->query('//a[@href]');
        $extNoFollow = [];
        $extDoFollow = [];

        if ($links) {
            foreach ($links as $link) {
                $href = trim($link->getAttribute('href'));
                $rel  = strtolower($link->getAttribute('rel'));
                if (!$href || str_starts_with($href, '#') || str_starts_with($href, 'tel:')
                    || str_starts_with($href, 'mailto:') || str_starts_with($href, 'javascript:')) {
                    continue;
                }
                $parsed     = parse_url($href);
                $linkDomain = $this->getRootDomain($parsed['host'] ?? '');
                if ($linkDomain && $linkDomain !== $baseDomain) {
                    if (str_contains($rel, 'nofollow')) {
                        $extNoFollow[] = $href;
                    } else {
                        $extDoFollow[] = $href;
                    }
                }
            }
        }

        $allExternal = array_merge($extDoFollow, $extNoFollow);

        if (empty($allExternal)) {
            return $this->result(true, 'No external links found in footer — footer is clean.', '[OK] No external links in footer.');
        }

        $detail = count($extDoFollow) . ' without nofollow, ' . count($extNoFollow) . ' with nofollow. Links: '
                . implode(', ', array_slice($allExternal, 0, 5));
        return $this->result(false, "External links found: $detail", "[WARN] External links in footer — $detail");
    }

    /* ------------------------------------------------------------------ */
    /*  12. Table Responsive  (Column P)                                    */
    /* ------------------------------------------------------------------ */

    public function checkTableResponsive(): array
    {
        if (!$this->xpath) {
            return $this->result(false, 'DOM unavailable.', '[WARN] Table responsive — DOM unavailable.');
        }

        $tables = $this->xpath->query('//table');
        if (!$tables || $tables->length === 0) {
            return $this->result(true, 'No tables found on page — not applicable.', '[OK] Table responsive — no tables found.');
        }

        $totalTables = $tables->length;
        $badTables   = 0;

        foreach ($tables as $table) {
            $isResponsive = false;

            $parent = $table->parentNode;
            while ($parent && $parent->nodeName !== 'body') {
                $cls = strtolower($parent->getAttribute('class') ?? '');
                $sty = strtolower($parent->getAttribute('style') ?? '');
                if (str_contains($cls, 'table-responsive') || str_contains($cls, 'responsive')
                    || str_contains($cls, 'overflow') || str_contains($sty, 'overflow-x')) {
                    $isResponsive = true;
                    break;
                }
                $parent = $parent->parentNode;
            }

            if (!$isResponsive) {
                $style = strtolower($table->getAttribute('style') ?? '');
                $width = strtolower($table->getAttribute('width') ?? '');
                if (str_contains($style, 'overflow') || $width === '100%' || str_contains($style, 'width:100%')) {
                    $isResponsive = true;
                }
            }

            if (!$isResponsive) {
                $cls = strtolower($table->getAttribute('class') ?? '');
                if (str_contains($cls, 'table')) $isResponsive = true;
            }

            if (!$isResponsive) $badTables++;
        }

        if ($badTables > 0 && preg_match('/table\s*\{[^}]*overflow-x\s*:\s*auto/i', $this->html)) {
            $badTables = 0;
        }

        $pass   = $badTables === 0;
        $detail = $pass
            ? "All $totalTables table(s) are wrapped in responsive containers."
            : "$badTables/$totalTables table(s) lack responsive wrappers.";
        $log    = '[' . ($pass ? 'OK' : 'WARN') . "] Table Responsive — $detail";

        return $this->result($pass, $detail, $log);
    }

    /* ------------------------------------------------------------------ */
    /*  13. Content Justified  (Column Q)                                   */
    /* ------------------------------------------------------------------ */

    public function checkContentJustified(): array
    {
        $htmlLow = strtolower($this->html);

        $justifiedInline = (bool) preg_match('/(?:text-align\s*:\s*justify)/i', $this->html);
        $justifiedClass  = (bool) (preg_match('/<style[^>]*>(.*?)<\/style>/si', $this->html, $styleMatch)
            && preg_match('/text-align\s*:\s*justify/i', $styleMatch[1] ?? ''));
        $justifiedUtil   = str_contains($htmlLow, 'text-justify')
            || (bool) preg_match('/class=["\']([^"\']*justify[^"\']*)["\']/', $htmlLow);

        $domJustified = false;
        if ($this->xpath) {
            $paras = $this->xpath->query('//p[@style] | //div[@style] | //section[@style] | //span[@style]');
            if ($paras) {
                foreach ($paras as $p) {
                    if (str_contains(strtolower($p->getAttribute('style')), 'justify')) {
                        $domJustified = true;
                        break;
                    }
                }
            }
        }

        $pass    = $justifiedInline || $justifiedClass || $justifiedUtil || $domJustified;
        $signals = [];
        if ($justifiedInline) $signals[] = 'inline style';
        if ($justifiedClass)  $signals[] = 'stylesheet';
        if ($justifiedUtil)   $signals[] = 'utility class';
        if ($domJustified)    $signals[] = 'element style attribute';

        $detail = $pass
            ? 'text-align: justify found via: ' . implode(', ', $signals)
            : 'No text-align: justify found in inline styles, <style> blocks, or utility classes.';
        $log    = '[' . ($pass ? 'OK' : 'WARN') . "] Content Justified — $detail";

        return $this->result($pass, $detail, $log);
    }

    /* ------------------------------------------------------------------ */
    /*  14. CTA (Buttons in Content)  (Column R)                            */
    /* ------------------------------------------------------------------ */

    public function checkCTA(): array
    {
        if (!$this->xpath) {
            return $this->result(false, 'DOM unavailable.', '[WARN] CTA — DOM unavailable.');
        }

        $ctaNodes = $this->xpath->query(
            '//main//button | //main//a[contains(@class,"btn") or contains(@class,"cta") or contains(@class,"button")]
            | //section//button | //section//a[contains(@class,"btn") or contains(@class,"cta") or contains(@class,"button")]
            | //article//button | //div[contains(@class,"content")]//button
            | //div[contains(@class,"hero")]//a | //div[contains(@class,"banner")]//a
            | //div[contains(@class,"cta")] | //section[contains(@class,"cta")]'
        );

        $ctaCount  = $ctaNodes ? $ctaNodes->length : 0;
        $ctaLabels = [];

        if ($ctaNodes) {
            foreach ($ctaNodes as $idx => $node) {
                if ($idx >= 5) break;
                $text = trim($node->textContent);
                if (strlen($text) > 1 && strlen($text) < 80) $ctaLabels[] = '"' . $text . '"';
            }
        }

        $ctaKeywords = ['book', 'appointment', 'consult', 'call now', 'contact', 'get started',
                        'enquire', 'enquiry', 'free', 'schedule', 'learn more', 'read more',
                        'view', 'explore', 'register', 'sign up', 'whatsapp'];
        $kwFound  = false;
        $kwMatches = [];

        $allBtns = $this->xpath->query('//button | //a[contains(@class,"btn")] | //input[@type="submit"] | //input[@type="button"]');
        if ($allBtns) {
            foreach ($allBtns as $btn) {
                $txt = strtolower(trim($btn->textContent . ' ' . $btn->getAttribute('value')));
                foreach ($ctaKeywords as $kw) {
                    if (str_contains($txt, $kw) && !in_array($kw, $kwMatches, true)) {
                        $kwMatches[] = $kw;
                        $kwFound     = true;
                    }
                }
            }
        }

        $pass   = $ctaCount > 0 || $kwFound;
        $detail = $pass
            ? "CTA elements found: $ctaCount button/CTA element(s)"
              . ($ctaLabels  ? '. Examples: '    . implode(', ', $ctaLabels)  : '')
              . ($kwMatches  ? '. CTA keywords: ' . implode(', ', $kwMatches) : '')
            : 'No CTA buttons or call-to-action elements found in page content area.';
        $log    = '[' . ($pass ? 'OK' : 'WARN') . "] CTA — $detail";

        return $this->result($pass, $detail, $log);
    }

    /* ------------------------------------------------------------------ */
    /*  15. Form (Class, ID, Thank You Page)  (Column S)                    */
    /* ------------------------------------------------------------------ */

    public function checkForm(): array
    {
        if (!$this->xpath) {
            return $this->result(false, 'DOM unavailable.', '[WARN] Form check — DOM unavailable.');
        }

        $forms = $this->xpath->query('//form');
        if (!$forms || $forms->length === 0) {
            return $this->result(false, 'No <form> elements found on page.', '[WARN] Form — no forms found on page.');
        }

        $issues       = [];
        $formCount    = $forms->length;
        $noId         = 0;
        $noClass      = 0;
        $hasThankYou  = false;
        $thankYouNote = '';

        foreach ($forms as $form) {
            if (!$form->getAttribute('id'))    $noId++;
            if (!$form->getAttribute('class')) $noClass++;

            $action = strtolower($form->getAttribute('action') ?? '');
            if (str_contains($action, 'thank') || str_contains($action, 'success') || str_contains($action, 'thankyou')) {
                $hasThankYou  = true;
                $thankYouNote = "form action points to: $action";
            }
        }

        $htmlLow = strtolower($this->html);
        if (!$hasThankYou) {
            foreach (['/thank[\-_]?you/i', '/thank-you/i', '/thankyou/i', '/success[\-_]?page/i', '/confirmation/i'] as $p) {
                if (preg_match($p, $htmlLow)) {
                    $hasThankYou  = true;
                    $thankYouNote = 'thank-you / confirmation keyword found in page source';
                    break;
                }
            }
        }

        if (!$hasThankYou) {
            $parsed  = parse_url($this->url);
            $baseUrl = ($parsed['scheme'] ?? 'https') . '://' . ($parsed['host'] ?? '');
            foreach (["$baseUrl/thank-you/", "$baseUrl/thank-you", "$baseUrl/thankyou/", "$baseUrl/success/"] as $tyUrl) {
                if ($this->headRequestOk($tyUrl)) {
                    $hasThankYou  = true;
                    $thankYouNote = "Thank you page found at: $tyUrl";
                    break;
                }
            }
        }

        if ($noId > 0)     $issues[] = "$noId/$formCount form(s) missing id attribute";
        if ($noClass > 0)  $issues[] = "$noClass/$formCount form(s) missing class attribute";
        if (!$hasThankYou) $issues[] = 'No thank-you page or success redirect detected';

        $pass   = empty($issues);
        $detail = $pass
            ? "$formCount form(s) found. All have id & class. Thank-you: $thankYouNote"
            : implode('; ', $issues) . ($thankYouNote ? " | $thankYouNote" : '');
        $log    = '[' . ($pass ? 'OK' : 'WARN') . "] Form — $detail";

        return $this->result($pass, $detail, $log);
    }

    /* ------------------------------------------------------------------ */
    /*  16. GA, GTM, OG Tags  (Column T)                                    */
    /* ------------------------------------------------------------------ */

    public function checkGAGTMOGTags(): array
    {
        $htmlLow = strtolower($this->html);
        $issues  = [];
        $found   = [];

        $hasGA = str_contains($htmlLow, 'google-analytics.com')
            || str_contains($htmlLow, 'gtag(')
            || str_contains($htmlLow, "ga('send'")
            || str_contains($htmlLow, "ga('create'")
            || preg_match('/g-[a-z0-9]{8,}/i', $this->html)
            || preg_match('/ua-\d{5,}-\d/i', $this->html);

        $hasGA ? $found[] = 'Google Analytics (GA)' : $issues[] = 'Google Analytics not detected';

        $hasGTM = str_contains($htmlLow, 'googletagmanager.com')
            || str_contains($htmlLow, 'gtm.js')
            || preg_match('/gtm-[a-z0-9]{5,}/i', $this->html);

        $hasGTM ? $found[] = 'Google Tag Manager (GTM)' : $issues[] = 'Google Tag Manager not detected';

        $ogChecks = ['og:title', 'og:description', 'og:image', 'og:url', 'og:type'];
        $ogFound  = [];

        if ($this->xpath) {
            foreach ($ogChecks as $prop) {
                $nodes = $this->xpath->query("//meta[@property='$prop' or @name='$prop']");
                if ($nodes && $nodes->length > 0 && $nodes->item(0)->getAttribute('content')) {
                    $ogFound[] = $prop;
                }
            }
        } else {
            foreach ($ogChecks as $prop) {
                if (preg_match('/' . preg_quote($prop, '/') . '/i', $this->html)) $ogFound[] = $prop;
            }
        }

        $hasOG = count($ogFound) >= 3;
        if ($hasOG) {
            $found[] = 'OG Tags (' . implode(', ', $ogFound) . ')';
        } else {
            $issues[] = 'OG Tags incomplete — missing: ' . implode(', ', array_diff($ogChecks, $ogFound));
        }

        $pass   = $hasGA && $hasGTM && $hasOG;
        $detail = ($found  ? '✔ Found: '   . implode(' | ', $found)  : '') .
                  ($issues ? ' ✘ Missing: ' . implode(' | ', $issues) : '');
        $log    = '[' . ($pass ? 'OK' : 'WARN') . "] GA/GTM/OG — " . ltrim($detail, ' ✔');

        return $this->result($pass, trim($detail), $log);
    }

    /* ------------------------------------------------------------------ */
    /*  17. Plugins Detected  (Column V)                                    */
    /* ------------------------------------------------------------------ */

    public function checkPlugins(): array
    {
        $htmlLow = strtolower($this->html);

        $pluginSignatures = [
            'RankMath'           => ['rank-math', 'rankmath', 'rank_math', 'rmseoPlugin', '"@type":"BreadcrumbList"'],
            'Yoast SEO'          => ['yoast', 'wpseo', 'yoast seo', '<!-- this site is optimized with the yoast'],
            'Elementor'          => ['elementor', 'elementor-kit', 'e-font-icon-svg', 'wp-content/plugins/elementor'],
            'Classic Editor'     => ['classic-editor', 'wp-classic-editor', '/plugins/classic-editor'],
            'Table of Contents'  => ['ez-toc', 'table-of-contents-plus', 'toc-list', 'wp-toc', 'simple-toc', 'tocplus', 'rank-math-toc'],
            'No Follow External' => ['nofollow-external', 'external-links', 'wp-external-links', 'nofollow_external', 'no-follow'],
        ];

        $detected    = [];
        $notDetected = [];

        foreach ($pluginSignatures as $plugin => $signatures) {
            $found = false;
            foreach ($signatures as $sig) {
                if (str_contains($htmlLow, strtolower($sig))) { $found = true; break; }
            }
            $found ? $detected[] = $plugin : $notDetected[] = $plugin;
        }

        $pass   = count($detected) >= 1;
        $detail = ($detected    ? '✔ Detected: '     . implode(', ', $detected)    : 'None detected') .
                  ($notDetected ? ' | ✘ Not found: ' . implode(', ', $notDetected) : '');
        $log    = '[' . ($pass ? 'OK' : 'WARN') . "] Plugins — Detected: " . implode(', ', $detected ?: ['none']);

        return $this->result($pass, trim($detail), $log);
    }

    /* ================================================================== */
    /*  Private Helpers                                                     */
    /* ================================================================== */

    private function result(bool $pass, string $detail, string $log): array
    {
        return ['pass' => $pass, 'detail' => $detail, 'log' => $log];
    }

    private function fetchHtml(): void
    {
        $ch = curl_init($this->url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; SEO-Checker/2.0; +https://seo-checker.local)',
            CURLOPT_HTTPHEADER     => ['Accept-Language: en-US,en;q=0.9'],
        ]);
        $html = curl_exec($ch);
        curl_close($ch);

        if (!$html) return;
        $this->html = $html;

        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $this->html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $this->dom   = $dom;
        $this->xpath = new DOMXPath($dom);
    }

    private function parseDomFragment(string $html): ?DOMDocument
    {
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
        return $dom;
    }

    private function getFooterHtml(): string
    {
        if (!$this->xpath) return '';
        $footerNodes = $this->xpath->query(
            '//footer | //div[contains(@class,"footer")] | //section[contains(@class,"footer")] | //div[contains(@id,"footer")]'
        );
        if (!$footerNodes || $footerNodes->length === 0) return '';
        return $this->dom->saveHTML($footerNodes->item(0));
    }

    private function getBodyText(): string
    {
        if (!$this->xpath) return '';
        $bodies = $this->xpath->query('//body');
        return $bodies && $bodies->length > 0 ? $bodies->item(0)->textContent : '';
    }

    private function headRequestOk(string $url): bool
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_NOBODY         => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $code >= 200 && $code < 400;
    }

    private function httpGet(string $url, int $timeout = 10): string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT      => 'SEO-Checker/2.0',
        ]);
        $result = curl_exec($ch);
        curl_close($ch);
        return $result ?: '';
    }

    private function getRootDomain(string $host): string
    {
        $host  = strtolower(trim($host));
        $parts = explode('.', $host);
        $count = count($parts);
        return $count >= 2 ? $parts[$count - 2] . '.' . $parts[$count - 1] : $host;
    }
}
