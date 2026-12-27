const UPSTREAM_ORIGIN = 'https://magic-hop-api-1.onrender.com';

// Đồng bộ với config/cors.php của Laravel Backend
const ALLOWED_ORIGINS = new Set([
    'https://magic-hop-api-1.onrender.com',
    'https://magic-hop.vercel.app',
]);

const ALLOWED_ORIGIN_PATTERNS = [
    /^http:\/\/127\.0\.0\.1(:\d+)?$/,                                      // PC App / Localhost IP
    /^https?:\/\/localhost(:\d+)?$/,                                       // Localhost HTTP & HTTPS mọi port
    /^capacitor:\/\/localhost$/,                                           // Capacitor Native (iOS)
    /^ionic:\/\/localhost$/,                                               // Ionic cũ / custom
    /^http:\/\/(192\.168|10|172\.(1[6-9]|2\d|3[01]))\.\d+\.\d+(:\d+)?$/,   // Test thiết bị thật qua LAN Wi-Fi
    /^https:\/\/magic-hop[a-zA-Z0-9-]*\.vercel\.app$/,                     // Vercel Preview branches
];

const DEFAULT_ALLOW_HEADERS =
    'Authorization, Content-Type, Accept, Origin, X-Requested-With, X-XSRF-TOKEN, Cache-Control';

function isAllowedOrigin(origin) {
    if (!origin) return false;
    if (ALLOWED_ORIGINS.has(origin)) return true;
    return ALLOWED_ORIGIN_PATTERNS.some((pattern) => pattern.test(origin));
}

function appendVary(headers, value) {
    const existing = headers.get('Vary');
    if (!existing) {
        headers.set('Vary', value);
        return;
    }
    const parts = existing.split(',').map((s) => s.trim().toLowerCase());
    if (!parts.includes(value.toLowerCase())) {
        headers.set('Vary', `${existing}, ${value}`);
    }
}

function applyCorsHeaders(headers, request) {
    const origin = request.headers.get('Origin');

    // Xóa các header CORS cũ từ upstream để tránh trùng lặp (duplicate header gây fail CORS)
    headers.delete('Access-Control-Allow-Origin');
    headers.delete('Access-Control-Allow-Credentials');
    headers.delete('Access-Control-Allow-Methods');
    headers.delete('Access-Control-Allow-Headers');
    headers.delete('Access-Control-Expose-Headers');
    headers.delete('Access-Control-Max-Age');

    if (origin && isAllowedOrigin(origin)) {
        // Phải trả đúng Origin cụ thể (không dùng "*") khi đi kèm Credentials = true
        headers.set('Access-Control-Allow-Origin', origin);
        headers.set('Access-Control-Allow-Credentials', 'true');
        appendVary(headers, 'Origin');
    } else if (!origin) {
        // Request không qua trình duyệt (cURL, native HTTP client, v.v.)
        headers.set('Access-Control-Allow-Origin', '*');
    } else {
        appendVary(headers, 'Origin');
    }

    headers.set('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS, HEAD');

    const requestedHeaders = request.headers.get('Access-Control-Request-Headers');
    headers.set('Access-Control-Allow-Headers', requestedHeaders || DEFAULT_ALLOW_HEADERS);
    if (requestedHeaders) {
        appendVary(headers, 'Access-Control-Request-Headers');
    }

    headers.set('Access-Control-Max-Age', '86400');
}

export default {
    async fetch(request, env) {
        const origin = request.headers.get("Origin") || "*";
        const corsHeaders = buildCorsHeaders(origin);

        // Xử lý Preflight OPTIONS request
        if (request.method === "OPTIONS") {
            return new Response(null, {
                status: 204,
                headers: corsHeaders,
            });
        }

        const upstreamOrigin = (env.UPSTREAM_ORIGIN || "").replace(/\/+$/, "");
        if (!upstreamOrigin) {
            return jsonResponse(
                { ok: false, code: "MISSING_UPSTREAM_ORIGIN", message: "Worker chưa cấu hình env.UPSTREAM_ORIGIN." },
                500,
                corsHeaders
            );
        }

        const url = new URL(request.url);

        // Route /verify: Giấu URL gốc trong code game, chỉ redirect khi người dùng bấm nút xác minh thủ công
        if (url.pathname === "/verify") {
            return Response.redirect(`${upstreamOrigin}/api/ping`, 302);
        }

        // Tạo URL đích tới backend Render
        const targetUrl = `${upstreamOrigin}${url.pathname}${url.search}`;

        // Chuẩn bị headers forward sang Render
        const forwardHeaders = new Headers(request.headers);
        forwardHeaders.set("Accept", "application/json");
        forwardHeaders.delete("host");

        // Giữ IP thật của người chơi để Laravel không bị rate-limit nhầm theo IP Cloudflare
        const clientIp = request.headers.get("CF-Connecting-IP");
        if (clientIp) {
            forwardHeaders.set("X-Forwarded-For", clientIp);
            forwardHeaders.set("X-Real-IP", clientIp);
        }

        try {
            const upstreamRes = await fetch(targetUrl, {
                method: request.method,
                headers: forwardHeaders,
                body: ["GET", "HEAD"].includes(request.method) ? undefined : request.body,
                redirect: "manual",
            });

            const contentType = upstreamRes.headers.get("Content-Type") || "";

            // Nếu Render trả về trang HTML (thường là bot challenge / xác minh con người)
            if (contentType.includes("text/html")) {
                return jsonResponse(
                    {
                        ok: false,
                        code: "UPSTREAM_CHALLENGE_REQUIRED",
                        message: "Máy chủ đang yêu cầu xác minh kết nối.",
                        retry_after_sec: 30,
                    },
                    503,
                    corsHeaders
                );
            }

            // Copy response headers từ Render và gắn CORS của Worker
            const responseHeaders = new Headers(upstreamRes.headers);
            for (const [key, value] of Object.entries(corsHeaders)) {
                responseHeaders.set(key, value);
            }

            return new Response(upstreamRes.body, {
                status: upstreamRes.status,
                statusText: upstreamRes.statusText,
                headers: responseHeaders,
            });
        } catch (err) {
            return jsonResponse(
                {
                    ok: false,
                    code: "UPSTREAM_UNREACHABLE",
                    message: "Không thể kết nối tới máy chủ API.",
                },
                502,
                corsHeaders
            );
        }
    },
};

function buildCorsHeaders(origin) {
    return {
        "Access-Control-Allow-Origin": origin,
        "Access-Control-Allow-Methods": "GET, POST, PUT, PATCH, DELETE, OPTIONS",
        "Access-Control-Allow-Headers": "Content-Type, Authorization, X-Requested-With, Accept",
        "Access-Control-Allow-Credentials": "true",
        "Vary": "Origin",
    };
}

function jsonResponse(data, status, corsHeaders) {
    return new Response(JSON.stringify(data), {
        status,
        headers: {
            "Content-Type": "application/json; charset=utf-8",
            ...corsHeaders,
        },
    });
}