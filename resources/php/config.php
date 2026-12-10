<?php

if (!defined('SITE_DOMAIN')) {
    define('SITE_DOMAIN', env('APP_DOMAIN', 'localhost'));
}
if (!defined('SITE_URI')) {
    define('SITE_URI', rtrim(env('APP_URL', 'http://localhost'), '/') . '/');
}
if (!defined('SITE_URI2')) {
    define('SITE_URI2', SITE_URI);
}
if (!defined('CONTENT_CONTENT')) {
    define('CONTENT_CONTENT', rtrim(env('CONTENT_URL', SITE_URI . 'content'), '/') . '/');
}
if (!defined('CONTENT_WEBASSETS')) {
    define('CONTENT_WEBASSETS', CONTENT_CONTENT . 'webassets/');
}
if (!defined('CONTENT_ASSETS')) {
    define('CONTENT_ASSETS', 'assets/');
}
if (!defined('CONTENT_ASSETS_ITEMS')) {
    define('CONTENT_ASSETS_ITEMS', 'assets/items/');
}
if (!defined('DEFAULT_CONTENT_PATH')) {
    define('DEFAULT_CONTENT_PATH', rtrim(CONTENT_CONTENT, '/'));
}
if (!defined('MEDIA_URI')) {
    define('MEDIA_URI', rtrim(env('MEDIA_URL', SITE_URI . 'media'), '/') . '/');
}
if (!defined('AVATARS_URI')) {
    define('AVATARS_URI', rtrim(env('AVATARS_URL', SITE_URI . 'avatars'), '/') . '/');
}
if (!defined('WIDGETS_URI')) {
    define('WIDGETS_URI', rtrim(env('WIDGETS_URL', SITE_URI . 'widgets'), '/') . '/');
}
