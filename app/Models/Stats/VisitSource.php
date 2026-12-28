<?php

namespace App\Models\Stats;

/**
 * Where a visit came from: first by the UTM parameters, then by the referring site, then by the app whose browser is used.
 */
class VisitSource
{
    const LABELS = [
        'instagram_ad' => 'Instagram ad',
        'instagram_story' => 'Instagram Story',
        'instagram_bio' => 'Instagram profile link',
        'instagram_dm' => 'Instagram DM',
        'instagram_post' => 'Instagram post',
        'instagram_reel' => 'Instagram Reel',
        'instagram' => 'Instagram, other',
        'facebook_ad' => 'Facebook ad',
        'facebook' => 'Facebook',
        'google' => 'Google',
        'direct' => 'Direct or unknown',
        'other' => 'Other',
    ];

    /**
     * @return array{0: string, 1: string} the source, and for an unknown one its name
     */
    public static function find(string $utmSource, string $utmMedium, string $utmContent, string $referrer, string $userAgent): array
    {
        $network = self::network($utmSource, $referrer, $userAgent);
        $paid = preg_match('/^(paid|cpc|cpm|ppc|ads?)([_ -].*)?$/i', $utmMedium) === 1;

        if ($network === 'instagram') {
            return [match (true) {
                $paid => 'instagram_ad',
                strcasecmp($utmMedium, 'story') === 0 => 'instagram_story',
                strcasecmp($utmMedium, 'dm') === 0 => 'instagram_dm',
                strcasecmp($utmMedium, 'post') === 0 => 'instagram_post',
                strcasecmp($utmMedium, 'reel') === 0 => 'instagram_reel',
                // Instagram itself adds link_in_bio to a profile link without parameters.
                strcasecmp($utmMedium, 'bio') === 0, $utmContent === 'link_in_bio' => 'instagram_bio',
                default => 'instagram',
            }, ''];
        }
        if ($network === 'facebook') {
            return [$paid ? 'facebook_ad' : 'facebook', ''];
        }

        return in_array($network, ['google', 'direct']) ? [$network, ''] : ['other', mb_substr($network, 0, 60)];
    }

    private static function network(string $utmSource, string $referrer, string $userAgent): string
    {
        $utmSource = mb_strtolower($utmSource);
        if ($utmSource !== '') {
            return match ($utmSource) {
                'ig', 'instagram' => 'instagram',
                'fb', 'facebook', 'msg', 'messenger', 'an' => 'facebook', // How Meta names its networks in ads
                default => $utmSource,
            };
        }

        return match (true) {
            preg_match('/(^|\.)instagram\.com$/', $referrer) === 1 => 'instagram',
            preg_match('/(^|\.)(facebook|messenger)\.com$/', $referrer) === 1 => 'facebook',
            preg_match('/(^|\.)google\.[a-z.]+$/', $referrer) === 1 => 'google',
            $referrer !== '' => $referrer,
            str_contains($userAgent, 'Instagram') => 'instagram',
            preg_match('/FBAN|FBAV/', $userAgent) === 1 => 'facebook',
            default => 'direct',
        };
    }
}
