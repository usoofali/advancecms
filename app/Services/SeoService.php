<?php

namespace App\Services;

use App\Models\WebsiteSetting;
use Illuminate\Support\Str;
use Throwable;

class SeoService
{
    /**
     * Public routes that search engines should index.
     *
     * @var array<int, string>
     */
    private const INDEXABLE_ROUTES = [
        'home',
        'about',
        'programs',
        'contact',
        'apply',
    ];

    /**
     * Cached WebsiteSetting key-value map for the current request.
     *
     * @var array<string, string>|null
     */
    private ?array $settingsCache = null;

    /**
     * Resolve SEO metadata for the given route name and optional page title.
     *
     * @return array{
     *     site_name: string,
     *     title: string,
     *     description: string,
     *     canonical: string,
     *     robots: string,
     *     og_type: string,
     *     og_image: ?string,
     *     og_image_width: int,
     *     og_image_height: int,
     *     og_image_alt: string,
     *     twitter_handle: ?string,
     *     google_site_verification: ?string
     * }
     */
    public function forRoute(?string $routeName, ?string $pageTitle = null): array
    {
        $siteName = $this->siteName();
        $pageMeta = $this->resolvePageMeta($routeName, $pageTitle);
        $isIndexable = $routeName !== null && in_array($routeName, self::INDEXABLE_ROUTES, true);

        if ($routeName === 'home' && ! config('app.enable_landing_page', false)) {
            $isIndexable = false;
        }

        $verification = trim((string) config('seo.google_site_verification', ''));
        $twitterHandle = trim((string) config('seo.twitter_handle', ''));

        return [
            'site_name' => $siteName,
            'title' => $pageMeta['title'],
            'description' => $pageMeta['description'],
            'canonical' => url()->current(),
            'robots' => $isIndexable ? 'index, follow' : 'noindex, nofollow',
            'og_type' => 'website',
            'og_image' => $this->resolveOgImage(),
            'og_image_width' => (int) config('seo.og_image_width', 1200),
            'og_image_height' => (int) config('seo.og_image_height', 630),
            'og_image_alt' => $siteName,
            'twitter_handle' => $twitterHandle !== '' ? $twitterHandle : null,
            'google_site_verification' => $verification !== '' ? $verification : null,
        ];
    }

    /**
     * Return per-route title and description map for client-side Vue Router sync.
     *
     * @return array<string, array{title: string, description: string, url: string}>
     */
    public function spaPagesMeta(): array
    {
        $pages = [];

        foreach (['home', 'about', 'programs', 'contact'] as $routeName) {
            $meta = $this->resolvePageMeta($routeName);
            $pages[$routeName] = [
                'title' => $meta['title'],
                'description' => $meta['description'],
                'url' => match ($routeName) {
                    'home' => url('/'),
                    default => url('/'.$routeName),
                },
            ];
        }

        return $pages;
    }

    /**
     * Build Schema.org EducationalOrganization JSON-LD structured data.
     *
     * @return array<string, mixed>
     */
    public function organizationSchema(): array
    {
        $settings = $this->websiteSettings();
        $siteName = $this->siteName();

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'EducationalOrganization',
            'name' => $siteName,
            'url' => url('/'),
        ];

        $description = $this->cleanText($settings['about_text'] ?? $settings['hero_subtitle'] ?? '');
        if ($description !== '') {
            $schema['description'] = Str::limit($description, 280);
        }

        $logo = $this->toAbsoluteUrl(config('theme.apple_touch_icon'));
        if ($logo !== null) {
            $schema['logo'] = $logo;
        }

        $ogImage = $this->resolveOgImage();
        if ($ogImage !== null) {
            $schema['image'] = $ogImage;
        }

        $email = trim((string) ($settings['contact_email'] ?? ''));
        if ($email !== '') {
            $schema['email'] = $email;
        }

        $phone = trim((string) ($settings['contact_phone'] ?? ''));
        if ($phone !== '') {
            $schema['telephone'] = $phone;
        }

        $address = trim((string) ($settings['address'] ?? ''));
        if ($address !== '') {
            $schema['address'] = [
                '@type' => 'PostalAddress',
                'streetAddress' => $address,
            ];
        }

        $sameAs = array_values(array_filter([
            trim((string) ($settings['social_facebook'] ?? '')),
            trim((string) ($settings['social_twitter'] ?? '')),
            trim((string) ($settings['social_linkedin'] ?? '')),
            trim((string) config('seo.google_business_url', '')),
        ], fn (string $url): bool => $url !== ''));

        if ($sameAs !== []) {
            $schema['sameAs'] = $sameAs;
        }

        $mapsUrl = trim((string) config('seo.google_maps_url', ''));
        if ($mapsUrl !== '') {
            $schema['hasMap'] = $mapsUrl;
        }

        return $schema;
    }

    /**
     * Resolve the public website/institution name.
     */
    public function siteName(): string
    {
        $settings = $this->websiteSettings();
        $fromSettings = trim((string) ($settings['website_name'] ?? ''));

        if ($fromSettings !== '' && $fromSettings !== 'Advance CMS') {
            return $fromSettings;
        }

        $appName = trim((string) config('app.name', ''));

        if ($appName !== '') {
            return $appName;
        }

        return $fromSettings !== '' ? $fromSettings : 'Advance CMS';
    }

    /**
     * Resolve Open Graph image URL with fallback chain.
     */
    public function resolveOgImage(): ?string
    {
        $configured = trim((string) config('seo.og_image', ''));
        if ($configured !== '') {
            return $this->toAbsoluteUrl($configured);
        }

        $settings = $this->websiteSettings();
        $heroImage = trim((string) ($settings['hero_image'] ?? ''));
        if ($heroImage !== '') {
            return $this->toAbsoluteUrl($heroImage);
        }

        return $this->toAbsoluteUrl(config('theme.apple_touch_icon'));
    }

    /**
     * Resolve page-specific title and meta description.
     *
     * @return array{title: string, description: string}
     */
    private function resolvePageMeta(?string $routeName, ?string $pageTitle = null): array
    {
        $siteName = $this->siteName();
        $settings = $this->websiteSettings();

        $heroSubtitle = $this->cleanText($settings['hero_subtitle'] ?? '');
        $aboutText = $this->cleanText($settings['about_text'] ?? '');
        $address = $this->cleanText($settings['address'] ?? '');

        $defaults = match ($routeName) {
            'home' => [
                'title' => "{$siteName} — Official Academic & Admissions Portal",
                'description' => $heroSubtitle !== ''
                    ? Str::limit($heroSubtitle, 160)
                    : "Official website and academic portal for {$siteName}. Explore accredited programs, online admissions, and student services.",
            ],
            'about' => [
                'title' => "About Us — {$siteName}",
                'description' => $aboutText !== ''
                    ? Str::limit($aboutText, 160)
                    : "Learn about {$siteName}, our history, mission, vision, and commitment to academic excellence.",
            ],
            'programs' => [
                'title' => "Academic Programs — {$siteName}",
                'description' => "Browse accredited academic programs, departments, and admission pathways offered at {$siteName}.",
            ],
            'contact' => [
                'title' => "Contact Us — {$siteName}",
                'description' => $address !== ''
                    ? Str::limit("Contact {$siteName} at {$address} for admissions, academic inquiries, and student support.", 160)
                    : "Get in touch with {$siteName} for admissions inquiries, campus location, and student support.",
            ],
            'apply' => [
                'title' => "Online Admissions Application — {$siteName}",
                'description' => "Apply online for admission into {$siteName}. Purchase your application form and track your admission status.",
            ],
            default => [
                'title' => filled($pageTitle) ? "{$pageTitle} — {$siteName}" : $siteName,
                'description' => $heroSubtitle !== ''
                    ? Str::limit($heroSubtitle, 160)
                    : "Official academic management portal for {$siteName}.",
            ],
        };

        $overrideTitle = $routeName !== null ? trim((string) config("seo.pages.{$routeName}.title", '')) : '';
        $overrideDescription = $routeName !== null ? trim((string) config("seo.pages.{$routeName}.description", '')) : '';

        return [
            'title' => $overrideTitle !== '' ? $overrideTitle : $defaults['title'],
            'description' => $overrideDescription !== '' ? $overrideDescription : $defaults['description'],
        ];
    }

    /**
     * Load WebsiteSetting entries safely with in-request caching.
     *
     * @return array<string, string>
     */
    private function websiteSettings(): array
    {
        if ($this->settingsCache !== null) {
            return $this->settingsCache;
        }

        try {
            $this->settingsCache = WebsiteSetting::query()
                ->pluck('value', 'key')
                ->map(fn ($value): string => (string) $value)
                ->toArray();
        } catch (Throwable) {
            $this->settingsCache = [];
        }

        return $this->settingsCache;
    }

    /**
     * Convert a relative or absolute path into an absolute URL.
     */
    private function toAbsoluteUrl(?string $path): ?string
    {
        $trimmed = trim((string) $path);
        if ($trimmed === '') {
            return null;
        }

        if (Str::startsWith($trimmed, ['http://', 'https://'])) {
            return $trimmed;
        }

        return url($trimmed);
    }

    /**
     * Strip HTML tags and collapse whitespace for clean meta descriptions.
     */
    private function cleanText(string $value): string
    {
        return trim((string) preg_replace('/\s+/', ' ', strip_tags($value)));
    }
}
