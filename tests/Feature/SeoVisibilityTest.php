<?php

use App\Models\User;
use App\Models\WebsiteSetting;
use App\Services\SeoService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('sitemap.xml lists public landing pages and apply route when landing page is enabled', function (): void {
    config()->set('app.enable_landing_page', true);

    $response = $this->get('/sitemap.xml');

    $response
        ->assertSuccessful()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', false)
        ->assertSee('<loc>'.url('/').'</loc>', false)
        ->assertSee('<loc>'.url('/about').'</loc>', false)
        ->assertSee('<loc>'.url('/programs').'</loc>', false)
        ->assertSee('<loc>'.url('/contact').'</loc>', false)
        ->assertSee('<loc>'.url('/apply').'</loc>', false);
});

test('sitemap.xml omits landing pages when landing page is disabled', function (): void {
    config()->set('app.enable_landing_page', false);

    $response = $this->get('/sitemap.xml');

    $response
        ->assertSuccessful()
        ->assertSee('<loc>'.url('/apply').'</loc>', false)
        ->assertDontSee('<loc>'.url('/about').'</loc>', false)
        ->assertDontSee('<loc>'.url('/programs').'</loc>', false)
        ->assertDontSee('<loc>'.url('/contact').'</loc>', false);
});

test('robots.txt disallows private routes and points to sitemap.xml', function (): void {
    $response = $this->get('/robots.txt');

    $response
        ->assertSuccessful()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee('User-agent: *', false)
        ->assertSee('Disallow: /dashboard', false)
        ->assertSee('Disallow: /cbt', false)
        ->assertSee('Sitemap: '.url('/sitemap.xml'), false);
});

test('apply page renders unique seo metadata, google verification, og image, and organization schema', function (): void {
    config()->set('app.name', 'Sahel College of Health');
    config()->set('seo.google_site_verification', 'google-verify-token-123');
    config()->set('seo.og_image', '/og-image_sahel.png');
    config()->set('seo.google_business_url', 'https://g.page/r/sahel-college');
    config()->set('seo.google_maps_url', 'https://maps.google.com/?cid=123456');

    WebsiteSetting::create(['key' => 'contact_email', 'value' => 'info@sahelcollege.edu.ng']);
    WebsiteSetting::create(['key' => 'contact_phone', 'value' => '+2348000000000']);
    WebsiteSetting::create(['key' => 'address', 'value' => 'Gusau, Zamfara State']);

    $response = $this->get(route('apply'));

    $response
        ->assertSuccessful()
        ->assertSee('<title>Online Admissions Application — Sahel College of Health</title>', false)
        ->assertSee('<meta name="robots" content="index, follow" />', false)
        ->assertSee('<meta name="google-site-verification" content="google-verify-token-123" />', false)
        ->assertSee('<meta property="og:image" content="'.url('/og-image_sahel.png').'" />', false)
        ->assertSee('<meta property="og:image:width" content="1200" />', false)
        ->assertSee('<meta property="og:image:height" content="630" />', false)
        ->assertSee('"@type":"EducationalOrganization"', false)
        ->assertSee('https://g.page/r/sahel-college', false)
        ->assertSee('https://maps.google.com/?cid=123456', false);
});

test('seo service generates unique titles and descriptions per page and falls back to hero image for og image', function (): void {
    config()->set('app.name', 'Landmark College');
    config()->set('app.enable_landing_page', true);
    config()->set('seo.og_image', null);

    WebsiteSetting::create(['key' => 'hero_image', 'value' => '/storage/website/campus.jpg']);
    WebsiteSetting::create(['key' => 'hero_subtitle', 'value' => 'Training future healthcare professionals.']);

    $seoService = app(SeoService::class);

    $home = $seoService->forRoute('home');
    $about = $seoService->forRoute('about');
    $programs = $seoService->forRoute('programs');
    $contact = $seoService->forRoute('contact');

    expect($home['title'])->not->toBe($about['title']);
    expect($about['title'])->not->toBe($programs['title']);
    expect($programs['title'])->not->toBe($contact['title']);
    expect($home['description'])->toBe('Training future healthcare professionals.');
    expect($home['og_image'])->toBe(url('/storage/website/campus.jpg'));
    expect($home['robots'])->toBe('index, follow');

    config()->set('seo.pages.about.title', 'Custom About Title');
    config()->set('seo.pages.about.description', 'Custom About Description');
    $aboutOverride = app(SeoService::class)->forRoute('about');
    expect($aboutOverride['title'])->toBe('Custom About Title');
    expect($aboutOverride['description'])->toBe('Custom About Description');
});

test('private routes like login and dashboard render noindex nofollow', function (): void {
    $this->get('/login')
        ->assertSuccessful()
        ->assertSee('<meta name="robots" content="noindex, nofollow" />', false);

    $user = User::factory()->create();
    $this->actingAs($user)
        ->get('/dashboard')
        ->assertSuccessful()
        ->assertSee('<meta name="robots" content="noindex, nofollow" />', false);
});
