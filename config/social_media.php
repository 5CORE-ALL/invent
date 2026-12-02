<?php

return [
    'graph_version' => env('SOCIAL_MEDIA_GRAPH_VERSION', 'v21.0'),
    'initial_sync_days' => (int) env('SOCIAL_MEDIA_INITIAL_SYNC_DAYS', 30),
    'daily_sync_days' => (int) env('SOCIAL_MEDIA_DAILY_SYNC_DAYS', 3),
    'post_lookback_days' => (int) env('SOCIAL_MEDIA_POST_LOOKBACK_DAYS', 30),
    'max_post_pages' => (int) env('SOCIAL_MEDIA_MAX_POST_PAGES', 5),
    'sync_queue' => env('SOCIAL_MEDIA_SYNC_QUEUE', 'social-media'),
    'schedule_time' => env('SOCIAL_MEDIA_SCHEDULE_TIME', '06:20'),
    'manager_emails' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SOCIAL_MEDIA_MANAGER_EMAILS', ''))
    ))),
    'linkedin_version' => env('SOCIAL_MEDIA_LINKEDIN_VERSION', '202608'),

    /*
    | Social Studio (publishing / calendar / inbox).
    | publisher_emails: extra people allowed to post, schedule and reply (managers always can).
    | oauth: developer-app credentials for the one-click "Connect" buttons. Register the callback
    |   {APP_URL}/social-media/studio/connect/{meta|linkedin|google|x|tiktok}/callback in each app.
    */
    'publisher_emails' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SOCIAL_MEDIA_PUBLISHER_EMAILS', ''))
    ))),
    'studio' => [
        'media_dir' => 'uploads/social-studio',
        'max_upload_kb' => (int) env('SOCIAL_STUDIO_MAX_UPLOAD_KB', 204800),
        'inbox_posts_per_account' => (int) env('SOCIAL_STUDIO_INBOX_POSTS', 15),
    ],
    'oauth' => [
        'meta' => [
            'client_id' => env('SOCIAL_META_APP_ID', env('META_APP_ID')),
            'client_secret' => env('SOCIAL_META_APP_SECRET', env('META_APP_SECRET')),
            'scopes' => 'pages_show_list,pages_manage_posts,pages_read_engagement,pages_manage_engagement,pages_read_user_content,read_insights,instagram_basic,instagram_content_publish,instagram_manage_comments,instagram_manage_insights,business_management',
        ],
        'linkedin' => [
            'client_id' => env('SOCIAL_LINKEDIN_CLIENT_ID'),
            'client_secret' => env('SOCIAL_LINKEDIN_CLIENT_SECRET'),
            'scopes' => 'openid profile w_member_social r_organization_social w_organization_social rw_organization_admin',
        ],
        'google' => [
            'client_id' => env('SOCIAL_GOOGLE_CLIENT_ID', env('GOOGLE_CLIENT_ID')),
            'client_secret' => env('SOCIAL_GOOGLE_CLIENT_SECRET', env('GOOGLE_CLIENT_SECRET')),
            'scopes' => 'https://www.googleapis.com/auth/youtube.force-ssl https://www.googleapis.com/auth/youtube.readonly https://www.googleapis.com/auth/yt-analytics.readonly',
        ],
        'x' => [
            'client_id' => env('SOCIAL_X_CLIENT_ID'),
            'client_secret' => env('SOCIAL_X_CLIENT_SECRET'),
            'scopes' => 'tweet.read tweet.write users.read offline.access media.write',
        ],
        'tiktok' => [
            'client_id' => env('SOCIAL_TIKTOK_CLIENT_KEY', env('TIKTOK_CLIENT_KEY')),
            'client_secret' => env('SOCIAL_TIKTOK_CLIENT_SECRET', env('TIKTOK_CLIENT_SECRET')),
            'scopes' => 'user.info.basic,video.list',
        ],
        'pinterest' => [
            'client_id' => env('SOCIAL_PINTEREST_APP_ID'),
            'client_secret' => env('SOCIAL_PINTEREST_APP_SECRET'),
            'scopes' => 'boards:read,boards:write,pins:read,pins:write,user_accounts:read',
        ],
        'threads' => [
            'client_id' => env('SOCIAL_THREADS_APP_ID'),
            'client_secret' => env('SOCIAL_THREADS_APP_SECRET'),
            'scopes' => 'threads_basic,threads_content_publish,threads_manage_replies,threads_read_replies',
        ],
        'reddit' => [
            'client_id' => env('SOCIAL_REDDIT_CLIENT_ID'),
            'client_secret' => env('SOCIAL_REDDIT_CLIENT_SECRET'),
            'scopes' => 'identity submit read history edit vote modposts mysubreddits',
            'user_agent' => env('SOCIAL_REDDIT_USER_AGENT', 'web:5core-social-studio:1.0 (by /u/5core)'),
        ],
        // Google Business Profile reuses the Google OAuth client; enable the "My Business" APIs in that project.
        'gbp' => [
            'client_id' => env('SOCIAL_GOOGLE_CLIENT_ID', env('GOOGLE_CLIENT_ID')),
            'client_secret' => env('SOCIAL_GOOGLE_CLIENT_SECRET', env('GOOGLE_CLIENT_SECRET')),
            'scopes' => 'https://www.googleapis.com/auth/business.manage',
        ],
        'tumblr' => [
            'client_id' => env('SOCIAL_TUMBLR_CLIENT_ID'),
            'client_secret' => env('SOCIAL_TUMBLR_CLIENT_SECRET'),
            'scopes' => 'basic write offline_access',
        ],
    ],

    /*
    | Official-API metric availability. "available" means the adapter requests
    | that field. A missing value in a real response is stored as not_available,
    | never as zero. "not_available" means the official API for that account
    | type does not provide the KPI.
    |
    | Engagement rate (internal, not an API field):
    |   engagement = sum of available likes/reactions + comments + shares + saves
    |   rate = engagement / impressions when impressions is available,
    |          otherwise engagement / reach when reach is available,
    |          otherwise not_available.
    | Combined rate uses summed numerators and denominators, not an average of rates.
    */
    'metrics' => [
        'facebook' => [
            'followers' => 'available',
            'following' => 'not_available',
            'impressions' => 'not_available',
            'reach' => 'available',
            'profile_views' => 'not_available',
            'website_clicks' => 'not_available',
            'likes' => 'available',
            'comments' => 'available',
            'shares' => 'available',
            'saves' => 'not_available',
            'clicks' => 'not_available',
            'video_views' => 'available',
            'watch_time' => 'not_available',
            'stories' => 'not_available',
        ],
        'instagram' => [
            'followers' => 'available',
            'following' => 'available',
            'impressions' => 'not_available',
            'reach' => 'available',
            'profile_views' => 'not_available',
            'website_clicks' => 'not_available',
            'likes' => 'available',
            'comments' => 'available',
            'shares' => 'available',
            'saves' => 'available',
            'clicks' => 'not_available',
            'video_views' => 'available',
            'watch_time' => 'available',
            'stories' => 'not_available',
        ],
        'linkedin' => [
            'followers' => 'available',
            'following' => 'not_available',
            'impressions' => 'available',
            'reach' => 'not_available',
            'profile_views' => 'not_available',
            'website_clicks' => 'not_available',
            'likes' => 'available',
            'comments' => 'available',
            'shares' => 'available',
            'saves' => 'not_available',
            'clicks' => 'available',
            'video_views' => 'not_available',
            'watch_time' => 'not_available',
            'stories' => 'not_available',
        ],
        'youtube' => [
            'followers' => 'available',
            'following' => 'not_available',
            'impressions' => 'not_available',
            'reach' => 'not_available',
            'profile_views' => 'not_available',
            'website_clicks' => 'not_available',
            'likes' => 'available',
            'comments' => 'available',
            'shares' => 'available',
            'saves' => 'not_available',
            'clicks' => 'not_available',
            'video_views' => 'available',
            'watch_time' => 'available',
            'completion' => 'available',
            'stories' => 'not_available',
        ],
        'tiktok' => [
            'followers' => 'available',
            'following' => 'available',
            'impressions' => 'not_available',
            'reach' => 'not_available',
            'profile_views' => 'not_available',
            'website_clicks' => 'not_available',
            'likes' => 'available',
            'comments' => 'available',
            'shares' => 'available',
            'saves' => 'not_available',
            'clicks' => 'not_available',
            'video_views' => 'available',
            'watch_time' => 'not_available',
            'stories' => 'not_available',
        ],
        'x' => [
            'followers' => 'available',
            'following' => 'available',
            'impressions' => 'available',
            'reach' => 'not_available',
            'profile_views' => 'not_available',
            'website_clicks' => 'not_available',
            'likes' => 'available',
            'comments' => 'available',
            'shares' => 'available',
            'saves' => 'available',
            'clicks' => 'not_available',
            'video_views' => 'available',
            'watch_time' => 'not_available',
            'stories' => 'not_available',
        ],
    ],
];
