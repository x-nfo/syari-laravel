<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\StoreProductReviewRequest;
use App\Http\Requests\Storefront\UpdateProductReviewRequest;
use App\Mail\ContactFormMail;
use App\Models\Article;
use App\Models\NewsletterSubscription;
use App\Models\Page;
use App\Models\ProductReview;
use App\Models\SiteSetting;
use App\Services\ProductReviewService;
use App\Support\ContentBlocks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ContentController extends Controller
{
    public function __construct(
        private readonly ProductReviewService $productReviewService,
    ) {}

    public function blogIndex(): Response
    {
        $articles = Article::query()
            ->with('featuredImageAsset')
            ->where('is_published', true)
            ->orderByDesc('published_at')
            ->latest()
            ->limit(24)
            ->get()
            ->map(static fn (Article $a): array => [
                'id' => $a->id,
                'slug' => $a->slug,
                'title' => $a->title,
                'excerpt' => $a->excerpt,
                'featured_image' => $a->featuredImageUrl(),
                'published_at' => $a->published_at?->format('d M Y'),
            ])
            ->all();

        return Inertia::render('storefront/blog-index', [
            'articles' => $articles,
        ]);
    }

    public function blogShow(string $lang, string $slug): Response
    {
        $article = Article::query()
            ->with('featuredImageAsset')
            ->where('slug', $slug)
            ->where('is_published', true)
            ->firstOrFail();

        return Inertia::render('storefront/blog-show', [
            'article' => [
                'slug' => $article->slug,
                'title' => $article->title,
                'body' => filled($article->body) ? Str::sanitizeHtml((string) $article->body) : '',
                'blocks' => ContentBlocks::present($article->contentBlocks()),
                'featured_image' => $article->featuredImageUrl(),
                'published_at' => $article->published_at?->format('d M Y'),
            ],
        ]);
    }

    public function about(): Response
    {
        return Inertia::render('storefront/about');
    }

    public function faq(): Response
    {
        return Inertia::render('storefront/faq');
    }

    public function howToBuy(): Response
    {
        return Inertia::render('storefront/how-to-buy');
    }

    public function privacy(): Response
    {
        return Inertia::render('storefront/privacy');
    }

    public function shipping(): Response
    {
        return Inertia::render('storefront/shipping');
    }

    public function terms(): Response
    {
        return Inertia::render('storefront/terms');
    }

    public function page(Request $request, string $lang, string $slug): Response|SymfonyResponse
    {
        $normalizedSlug = Page::normalizeSlug($slug);
        if ($normalizedSlug === '' || $normalizedSlug !== $slug) {
            abort(404);
        }

        if ($request->boolean('preview')) {
            $page = Page::query()
                ->where('slug', $slug)
                ->first();

            $user = $request->user('web');
            if ($page === null || $user === null || ! $user->can('view', $page)) {
                abort(404);
            }

            $response = Inertia::render('storefront/page', [
                'slug' => $page->slug,
                'title' => $page->title,
                'body' => $page->body !== '' ? Str::sanitizeHtml($page->body) : '',
                'isPreview' => ! $page->is_published,
            ])->toResponse($request);

            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            $response->headers->set('Cache-Control', 'no-store, max-age=0');

            return $response;
        }

        $page = Page::findPublishedCached($slug);
        if ($page === null) {
            abort(404);
        }

        return Inertia::render('storefront/page', [
            'slug' => $page['slug'],
            'title' => $page['title'],
            'body' => $page['body'] !== '' ? Str::sanitizeHtml($page['body']) : '',
            'isPreview' => false,
        ]);
    }

    public function contact(): Response
    {
        return Inertia::render('storefront/contact', [
            'contactEmail' => SiteSetting::current()->admin_email,
        ]);
    }

    public function submitContact(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150'],
            'subject' => ['nullable', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:2000'],
        ]);

        $adminEmail = SiteSetting::current()->admin_email ?: (string) config('services.karima.admin_email', 'info@karimasyari.com');

        Mail::to($adminEmail)->queue(new ContactFormMail(
            senderName: (string) $validated['name'],
            senderEmail: (string) $validated['email'],
            messageBody: (string) $validated['message'],
            subjectLine: isset($validated['subject']) ? (string) $validated['subject'] : null,
        ));

        return back()->with('success', 'Terima kasih, pesan Anda telah kami terima.');
    }

    public function subscribeNewsletter(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:150'],
        ]);

        NewsletterSubscription::query()->firstOrCreate([
            'email' => strtolower(trim((string) $validated['email'])),
        ]);

        return back()->with('success', 'Terima kasih telah berlangganan newsletter Karima Syari.');
    }

    public function submitReview(StoreProductReviewRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $validated = $request->validated();

        $this->productReviewService->submit(
            user: $user,
            productId: (int) $validated['product_id'],
            rating: (int) $validated['rating'],
            summary: (string) $validated['summary'],
            body: (string) $validated['body'],
        );

        return back()->with('success', 'Ulasan Anda telah dikirim dan menunggu moderasi.');
    }

    public function updateReview(UpdateProductReviewRequest $request, ProductReview $productReview): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $validated = $request->validated();

        $this->productReviewService->update(
            user: $user,
            review: $productReview,
            rating: (int) $validated['rating'],
            summary: (string) $validated['summary'],
            body: (string) $validated['body'],
        );

        return back()->with('success', 'Ulasan Anda telah diperbarui dan menunggu moderasi kembali.');
    }
}
