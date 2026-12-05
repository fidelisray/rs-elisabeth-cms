<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Cms;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Cms\CrmLeadTopicResource;
use App\Models\CrmLeadTopic;
use App\Support\ApiCacheInvalidator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;
use OpenApi\Attributes as OA;

class CrmLeadTopicApiController extends Controller
{
    #[OA\Get(
        path: '/api/v1/cms/lead-topics',
        summary: 'Get active CRM lead topics for general inquiry form',
        security: [['HmacAuth' => []]],
        tags: ['CrmLeads'],
        description: 'Returns active general inquiry topics ordered by sort_order for rs-elisabeth-web.'
    )]
    #[OA\Response(response: 200, description: 'Successful operation')]
    public function index(): AnonymousResourceCollection
    {
        $topics = Cache::remember(
            ApiCacheInvalidator::keyForModule('lead_topics'),
            now()->addHours(6),
            static fn () => CrmLeadTopic::query()->activeOrdered()->get()
        );

        return CrmLeadTopicResource::collection($topics);
    }
}
