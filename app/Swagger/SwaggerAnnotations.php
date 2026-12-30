<?php

namespace App\Swagger;

use OpenApi\Attributes as OA;

#[OA\Info(
    version: '1.0.0',
    title: 'RS Elisabeth CMS API',
    description: 'Headless CMS & Hybrid CRM REST API (/api/v1/*). All endpoints require server-to-server HMAC-SHA256 authentication with X-Cons-ID, X-Timestamp (Unix seconds, default tolerance +/- 5 minutes), and X-Signature headers. Signing patterns: (1) GET/HEAD: base64(HMAC-SHA256(timestamp + consId, secret)); (2) JSON write requests: base64(HMAC-SHA256(timestamp + consId + rawBody, secret)); (3) Multipart upload (/forms/{token}/uploads): base64(HMAC-SHA256(timestamp + consId + X-Content-SHA256, secret)).'
)]
#[OA\SecurityScheme(
    securityScheme: 'HmacAuth',
    type: 'apiKey',
    in: 'header',
    name: 'X-Signature',
    description: 'Required headers on every request: X-Cons-ID (registered client identifier), X-Timestamp (Unix timestamp in seconds), and X-Signature (base64 HMAC-SHA256 raw signature). Multipart uploads to /api/v1/forms/{token}/uploads also require X-Content-SHA256 (lowercase hex SHA-256 digest of the single uploaded file). Fallback transport for proxies that strip X-* headers: Authorization: CmsHmac cons_id=<ID>, timestamp=<UNIX_SEC>, signature=<BASE64>[, sha256=<64_HEX>].'
)]
class SwaggerAnnotations {}
