<?php
/**
 * Membership Level Icons & Color Themes for Paid Memberships Pro.
 *
 * Provides a distinct SVG icon and accent palette for each membership level
 * across Account, Levels, and Profile views.
 *
 * @package BuddyX_Child
 */

defined('ABSPATH') || exit;

if (!function_exists('enishi_get_membership_level_icon_data')) {
    /**
     * Resolve SVG icon and color theme for a PMPro membership level.
     *
     * @param string $level_name Membership level display name.
     * @param int    $level_id   Membership level ID (optional, used for deterministic fallback).
     * @return array{key:string, svg:string, bg:string, ico_bg:string, ico_fg:string}
     */
    function enishi_get_membership_level_icon_data($level_name = '', $level_id = 0)
    {
        $norm = strtolower(trim((string) $level_name));

        $presets = [
            'free' => [
                'key'    => 'free',
                'bg'     => '#f1f5f9',
                'ico_bg' => '#64748b',
                'ico_fg' => '#ffffff',
                'svg'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
            ],
            'month' => [
                'key'    => 'month',
                'bg'     => '#eff6ff',
                'ico_bg' => '#1d4ed8',
                'ico_fg' => '#ffffff',
                'svg'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/><path d="m9 16 2 2 4-4"/></svg>',
            ],
            'year' => [
                'key'    => 'year',
                'bg'     => '#eef2ff',
                'ico_bg' => '#4f46e5',
                'ico_fg' => '#ffffff',
                'svg'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/></svg>',
            ],
            'bronze' => [
                'key'    => 'bronze',
                'bg'     => '#fff7ed',
                'ico_bg' => '#c2410c',
                'ico_fg' => '#ffffff',
                'svg'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/></svg>',
            ],
            'silver' => [
                'key'    => 'silver',
                'bg'     => '#f8fafc',
                'ico_bg' => '#475569',
                'ico_fg' => '#ffffff',
                'svg'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>',
            ],
            'gold' => [
                'key'    => 'gold',
                'bg'     => '#fefce8',
                'ico_bg' => '#ca8a04',
                'ico_fg' => '#ffffff',
                'svg'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m2 4 3 12h14l3-12-6 7-4-7-4 7-6-7zm3 16h14"/></svg>',
            ],
            'platinum' => [
                'key'    => 'platinum',
                'bg'     => '#ecfeff',
                'ico_bg' => '#0891b2',
                'ico_fg' => '#ffffff',
                'svg'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12l4 6-10 13L2 9Z"/><path d="M11 3 8 9l4 13 4-13-3-6"/><path d="M2 9h20"/></svg>',
            ],
            'diamond' => [
                'key'    => 'diamond',
                'bg'     => '#f5f3ff',
                'ico_bg' => '#7c3aed',
                'ico_fg' => '#ffffff',
                'svg'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2.7 10.3a2.41 2.41 0 0 0 0 3.41l7.59 7.59a2.41 2.41 0 0 0 3.41 0l7.59-7.59a2.41 2.41 0 0 0 0-3.41l-7.59-7.59a2.41 2.41 0 0 0-3.41 0Z"/><path d="m8 12 4-4 4 4-4 4Z"/></svg>',
            ],
            'vip' => [
                'key'    => 'vip',
                'bg'     => '#fdf2f8',
                'ico_bg' => '#db2777',
                'ico_fg' => '#ffffff',
                'svg'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 0 0-2.91-.09z"/><path d="m12 15-3-3a22 22 0 0 1 2-3.95A12.88 12.88 0 0 1 22 2c0 2.72-.78 7.5-6 11a22.35 22.35 0 0 1-4 2z"/><path d="M9 12H4s.55-3.03 2-4c1.62-1.08 5 0 5 0"/><path d="M12 15v5s3.03-.55 4-2c1.08-1.62 0-5 0-5"/></svg>',
            ],
            'pro' => [
                'key'    => 'pro',
                'bg'     => '#fffbeb',
                'ico_bg' => '#d97706',
                'ico_fg' => '#ffffff',
                'svg'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>',
            ],
            'lifetime' => [
                'key'    => 'lifetime',
                'bg'     => '#ecfdf5',
                'ico_bg' => '#059669',
                'ico_fg' => '#ffffff',
                'svg'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18.178 8c5.096 0 5.096 8 0 8-5.095 0-7.133-8-12.739-8-4.585 0-4.585 8 0 8 5.606 0 7.644-8 12.74-8z"/></svg>',
            ],
            'creator' => [
                'key'    => 'creator',
                'bg'     => '#fef2f2',
                'ico_bg' => '#dc2626',
                'ico_fg' => '#ffffff',
                'svg'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"/></svg>',
            ],
        ];

        $keyword_map = [
            'free'       => 'free',
            'starter'    => 'free',
            'basic'      => 'free',
            'trial'      => 'free',
            'guest'      => 'free',
            'month'      => 'month',
            'year'       => 'year',
            'annual'     => 'year',
            'lifetime'   => 'lifetime',
            'forever'    => 'lifetime',
            'permanent'  => 'lifetime',
            'diamond'    => 'diamond',
            'ruby'       => 'diamond',
            'emerald'    => 'diamond',
            'platinum'   => 'platinum',
            'gold'       => 'gold',
            'silver'     => 'silver',
            'bronze'     => 'bronze',
            'copper'     => 'bronze',
            'vip'        => 'vip',
            'premium'    => 'vip',
            'enterprise' => 'vip',
            'creator'    => 'creator',
            'streamer'   => 'creator',
            'pro'        => 'pro',
            'plus'       => 'pro',
        ];

        foreach ($keyword_map as $keyword => $preset_key) {
            if ($norm !== '' && strpos($norm, $keyword) !== false && isset($presets[$preset_key])) {
                return $presets[$preset_key];
            }
        }

        // Deterministic fallback pool so every distinct level ID/name gets a unique icon
        $pool_keys = ['month', 'pro', 'gold', 'platinum', 'diamond', 'vip', 'year', 'creator', 'silver', 'lifetime'];
        $index     = (int) $level_id > 0
            ? ((int) $level_id - 1) % count($pool_keys)
            : (abs(crc32($norm !== '' ? $norm : 'default')) % count($pool_keys));

        return $presets[$pool_keys[$index]];
    }
}
