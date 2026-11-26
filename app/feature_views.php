<?php
declare(strict_types=1);
// BugBoard v1.6.1 compatibility shim.
// Task page renderers are defined in app/features.php (the canonical source).
// Older custom deployments may still require app/feature_views.php.
// Do not declare them a second time here.
if (!defined('BUGBOARD_BOOT')) { http_response_code(403); exit; }
