<?php

namespace App\Http\Controllers\Api\Cms;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Cms\ArticleResource;
use App\Models\Article;
use App\Support\ApiCacheInvalidator;
use App\Support\PageParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use OpenApi\Attributes as OA;

class ArticleApiController extends Controller
{
    #[OA\Get(
        path: '/cms/api/v1/articles',
        summary: 'Get list of articles',
        security: [['HmacAuth' => []]],
        tags: ['Articles'],
        description: 'Returns list of active articles with pagination.'
    )]
    #[OA\Response(response: 200, description: 'Successful operation')]
    public function index()
    {
        $page = PageParameter::from(request());
        $locale = app()->getLocale();

        $articles = Cache::remember(ApiCacheInvalidator::pageKeyForModule('articles', $page, $locale), now()->addHours(2), function () use ($page) {
            return Article::query()
                ->publishedLive()
                ->orderByEffectivePublishDate()
                ->paginate(12, ['*'], 'page', $page);
        });

        $pagination = (clone $articles)->withPath(request()->url())->appends('lang', $locale);

        return ArticleResource::collection($pagination);
    }

    #[OA\Get(
        path: '/cms/api/v1/articles/{identifier}',
        summary: 'Get article detail',
        security: [['HmacAuth' => []]],
        tags: ['Articles'],
        description: 'Returns an active article by numeric ID or by the exact slug in the selected locale. Slugs from other locales return 404. Use alternate_slugs to switch languages.'
    )]
    #[OA\Parameter(name: 'identifier', description: 'Article ID (numeric) or slug (string)', in: 'path', required: true)]
    #[OA\Parameter(name: 'lang', description: 'Content locale: id or en. Unsupported values use id.', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['id', 'en'], default: 'id'))]
    #[OA\Response(response: 200, description: 'Successful operation')]
    #[OA\Response(response: 404, description: 'Resource Not Found')]
    public function show($identifier): JsonResponse
    {
        $query = Article::query()->publishedLive();

        // Identifier numerik tetap lookup by ID; slug harus cocok dengan locale request.
        if (is_numeric($identifier)) {
            $query->where('id', (int) $identifier);
        } else {
            $query->whereTranslatedSlug($identifier);
        }

        $article = $query->first();

        if (! $article) {
            return response()->json([
                'success' => false,
                'status_code' => 404,
                'message' => 'Artikel tidak ditemukan.',
                'errors' => null,
            ], 404);
        }

        return (new ArticleResource($article))->response();
    }
}
