<?php
/**
 * En-Ishi Google SEO Meta Tags, Open Graph, Twitter Cards & Schema.org JSON-LD.
 *
 * Automatically skipped if a dedicated SEO plugin (Yoast, Rank Math, AIOSEO) is active.
 *
 * @package BuddyX_Child
 */

defined('ABSPATH') || exit;

if (defined('WPSEO_VERSION') || class_exists('RankMath') || defined('AIOSEO_VERSION')) {
    return;
}

if (!function_exists('enishi_seo_get_context')) {
    /**
     * Resolve SEO title, description, canonical URL, type, and image for the current request.
     *
     * @return array{title:string, description:string, url:string, type:string, image:string, site_name:string, noindex:bool}
     */
    function enishi_seo_get_context()
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }

        $site_name = get_bloginfo('name') ?: 'G-Maps+α';
        $tagline   = get_bloginfo('description') ?: 'Discover places, local businesses, community groups, live streams, and metaverse spaces.';

        $title       = $site_name;
        $description = $tagline;
        $type        = 'website';
        $image       = '';
        $noindex     = false;

        $req_uri  = isset($_SERVER['REQUEST_URI']) ? wp_unslash((string) $_SERVER['REQUEST_URI']) : '/';
        $req_path = trim((string) wp_parse_url($req_uri, PHP_URL_PATH), '/');
        $url      = home_url($req_path === '' ? '/' : ('/' . $req_path . '/'));

        // Site icon / custom logo fallback image
        $site_icon_id = (int) get_option('site_icon');
        if ($site_icon_id > 0) {
            $image = (string) wp_get_attachment_image_url($site_icon_id, 'full');
        }
        if ($image === '') {
            $custom_logo_id = (int) get_theme_mod('custom_logo');
            if ($custom_logo_id > 0) {
                $image = (string) wp_get_attachment_image_url($custom_logo_id, 'full');
            }
        }

        // Private / utility pages that should not be indexed by Google
        $noindex_slugs = [
            'membership-account',
            'membership-checkout',
            'membership-confirmation',
            'membership-invoice',
            'membership-cancel',
            'membership-login',
            'my-wallet',
            'my-account',
            'cart',
            'checkout',
            'error',
            'pt-login',
        ];
        foreach ($noindex_slugs as $slug) {
            if ($req_path === $slug || strpos($req_path, $slug . '/') === 0) {
                $noindex = true;
                break;
            }
        }
        if (is_search() || is_404()) {
            $noindex = true;
        }

        if (is_front_page() || is_home() || $req_path === 'maps') {
            $title       = $site_name . ' — ' . __('Smart Map, Local Business & Community Platform', 'buddyx-child');
            $description = __('Explore local places, restaurants, cafes, community groups, live streams, and interactive 3D metaverse spaces on G-Maps+α.', 'buddyx-child');
        } elseif (function_exists('bp_is_group') && bp_is_group() && function_exists('groups_get_current_group')) {
            $group = groups_get_current_group();
            if ($group && !empty($group->id)) {
                $gname       = (string) $group->name;
                $title       = $gname . ' — ' . __('Community Group', 'buddyx-child') . ' | ' . $site_name;
                $gdesc       = wp_strip_all_tags((string) ($group->description ?? ''));
                $description = $gdesc !== ''
                    ? wp_trim_words($gdesc, 28, '...')
                    : sprintf(__('Join %s group on %s to connect with members, share updates, and join live meetings.', 'buddyx-child'), $gname, $site_name);
                if (function_exists('bp_get_group_url')) {
                    $url = bp_get_group_url($group);
                }
                if (function_exists('bp_core_fetch_avatar')) {
                    $av = bp_core_fetch_avatar([
                        'item_id' => (int) $group->id,
                        'object'  => 'group',
                        'type'    => 'full',
                        'html'    => false,
                    ]);
                    if (!empty($av)) {
                        $image = (string) $av;
                    }
                }
            }
        } elseif (function_exists('bp_is_groups_directory') && bp_is_groups_directory()) {
            $title       = __('Community Groups', 'buddyx-child') . ' | ' . $site_name;
            $description = __('Discover and join active community groups, live rooms, and interest clubs on G-Maps+α.', 'buddyx-child');
        } elseif (function_exists('bp_is_user') && bp_is_user()) {
            $uid   = function_exists('bp_displayed_user_id') ? (int) bp_displayed_user_id() : 0;
            $udata = $uid > 0 ? get_userdata($uid) : false;
            if ($udata) {
                $dname       = $udata->display_name ?: $udata->user_login;
                $title       = $dname . ' (@' . $udata->user_login . ') | ' . $site_name;
                $description = sprintf(__('View %s\'s profile, posts, groups, and connections on %s.', 'buddyx-child'), $dname, $site_name);
                $type        = 'profile';
                $av          = get_avatar_url($uid, ['size' => 512]);
                if (!empty($av)) {
                    $image = (string) $av;
                }
            }
        } elseif (is_singular()) {
            $post_id    = get_queried_object_id();
            $post_title = get_the_title($post_id);
            if ($post_title !== '') {
                $title = $post_title . ' | ' . $site_name;
            }
            $type = is_single() ? 'article' : 'website';

            $raw_excerpt = has_excerpt($post_id)
                ? get_the_excerpt($post_id)
                : (string) get_post_field('post_content', $post_id);
            $clean_desc  = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags(strip_shortcodes($raw_excerpt))));
            if ($clean_desc !== '') {
                $description = wp_html_excerpt($clean_desc, 155, '...');
            }

            $thumb_url = get_the_post_thumbnail_url($post_id, 'large');
            if (!empty($thumb_url)) {
                $image = (string) $thumb_url;
            }

            $permalink = get_permalink($post_id);
            if (!empty($permalink)) {
                $url = (string) $permalink;
            }
        } elseif (is_archive()) {
            $arch_title  = wp_strip_all_tags(get_the_archive_title());
            $arch_desc   = wp_strip_all_tags(get_the_archive_description());
            $title       = ($arch_title !== '' ? $arch_title : __('Archive', 'buddyx-child')) . ' | ' . $site_name;
            if ($arch_desc !== '') {
                $description = wp_html_excerpt($arch_desc, 155, '...');
            }
        }

        $cached = [
            'title'       => wp_strip_all_tags($title),
            'description' => wp_html_excerpt(trim(preg_replace('/\s+/', ' ', wp_strip_all_tags($description))), 160, '...'),
            'url'         => esc_url_raw($url),
            'type'        => $type,
            'image'       => esc_url_raw($image),
            'site_name'   => wp_strip_all_tags($site_name),
            'noindex'     => $noindex,
        ];

        return $cached;
    }
}

/**
 * 1. Optimize <title> tag for Google Search.
 */
add_filter('pre_get_document_title', static function ($title) {
    $ctx = enishi_seo_get_context();
    return !empty($ctx['title']) ? $ctx['title'] : $title;
}, 99);

/**
 * 2. Configure robots meta for rich Google snippets & exclude private/checkout pages.
 */
add_filter('wp_robots', static function ($robots) {
    $ctx = enishi_seo_get_context();
    if (!empty($ctx['noindex'])) {
        $robots['noindex']  = true;
        $robots['nofollow'] = true;
        unset($robots['index'], $robots['follow']);
        return $robots;
    }

    if ((string) get_option('blog_public') !== '0') {
        $robots['index']             = true;
        $robots['follow']            = true;
        $robots['max-snippet']       = '-1';
        $robots['max-image-preview'] = 'large';
        $robots['max-video-preview'] = '-1';
    }

    return $robots;
}, 99);

/**
 * 3. Output Meta Description, Canonical, Open Graph, Twitter Cards, and Schema.org JSON-LD.
 */
add_action('wp_head', static function () {
    $ctx = enishi_seo_get_context();

    echo "\n<!-- En-Ishi SEO Meta -->\n";
    echo '<meta name="theme-color" content="#012068" />' . "\n";

    if ($ctx['description'] !== '') {
        echo '<meta name="description" content="' . esc_attr($ctx['description']) . '" />' . "\n";
    }

    // WordPress outputs rel=canonical only for singular posts/pages; add it for directories/archives/BP pages too
    if (!is_singular() && $ctx['url'] !== '') {
        echo '<link rel="canonical" href="' . esc_url($ctx['url']) . '" />' . "\n";
    }

    // Open Graph
    $locale = str_replace('-', '_', get_locale() ?: 'en_US');
    echo '<meta property="og:locale" content="' . esc_attr($locale) . '" />' . "\n";
    echo '<meta property="og:type" content="' . esc_attr($ctx['type']) . '" />' . "\n";
    echo '<meta property="og:title" content="' . esc_attr($ctx['title']) . '" />' . "\n";
    if ($ctx['description'] !== '') {
        echo '<meta property="og:description" content="' . esc_attr($ctx['description']) . '" />' . "\n";
    }
    if ($ctx['url'] !== '') {
        echo '<meta property="og:url" content="' . esc_url($ctx['url']) . '" />' . "\n";
    }
    echo '<meta property="og:site_name" content="' . esc_attr($ctx['site_name']) . '" />' . "\n";
    if ($ctx['image'] !== '') {
        echo '<meta property="og:image" content="' . esc_url($ctx['image']) . '" />' . "\n";
    }

    // Twitter Cards
    echo '<meta name="twitter:card" content="' . ($ctx['image'] !== '' ? 'summary_large_image' : 'summary') . '" />' . "\n";
    echo '<meta name="twitter:title" content="' . esc_attr($ctx['title']) . '" />' . "\n";
    if ($ctx['description'] !== '') {
        echo '<meta name="twitter:description" content="' . esc_attr($ctx['description']) . '" />' . "\n";
    }
    if ($ctx['image'] !== '') {
        echo '<meta name="twitter:image" content="' . esc_url($ctx['image']) . '" />' . "\n";
    }

    // Schema.org JSON-LD Graph
    $home_url = home_url('/');
    $schema_graph = [
        [
            '@type' => 'Organization',
            '@id'   => $home_url . '#organization',
            'name'  => $ctx['site_name'],
            'url'   => $home_url,
        ],
        [
            '@type'           => 'WebSite',
            '@id'             => $home_url . '#website',
            'url'             => $home_url,
            'name'            => $ctx['site_name'],
            'publisher'       => ['@id' => $home_url . '#organization'],
            'potentialAction' => [
                '@type'       => 'SearchAction',
                'target'      => home_url('/?s={search_term_string}'),
                'query-input' => 'required name=search_term_string',
            ],
        ],
        [
            '@type'       => ($ctx['type'] === 'article' ? 'Article' : 'WebPage'),
            '@id'         => $ctx['url'] . '#webpage',
            'url'         => $ctx['url'],
            'name'        => $ctx['title'],
            'description' => $ctx['description'],
            'isPartOf'    => ['@id' => $home_url . '#website'],
            'inLanguage'  => get_bloginfo('language') ?: 'en-US',
        ],
    ];

    if ($ctx['image'] !== '') {
        $schema_graph[0]['logo'] = [
            '@type' => 'ImageObject',
            'url'   => $ctx['image'],
        ];
    }

    $json_ld = [
        '@context' => 'https://schema.org',
        '@graph'   => $schema_graph,
    ];

    echo '<script type="application/ld+json">' . wp_json_encode($json_ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . '</script>' . "\n";
    echo "<!-- /En-Ishi SEO Meta -->\n";
}, 2);
