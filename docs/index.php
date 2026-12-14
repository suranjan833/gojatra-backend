<?php
/**
 * Scalar Interactive API Documentation
 * URL: https://gojatra.in/docs/ (or http://localhost/gojatra/back-end/docs/)
 */
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>GoJatra API Documentation</title>
    <style>
        body { margin: 0; padding: 0; }
    </style>
</head>
<body>
    <script
        id="api-reference"
        data-url="./openapi.php?v=<?php echo max(array_map('filemtime', glob(__DIR__ . '/*.php'))); ?>"
        data-configuration='<?php echo json_encode([
            'theme' => 'default',
            'layout' => 'modern',
            'darkMode' => true,
            'showSidebar' => true,
            'hideModels' => false,
            'defaultHttpClient' => [
                'targetKey' => 'shell',
                'clientKey' => 'curl',
            ],
        ]); ?>'
    ></script>
    <script src="https://cdn.jsdelivr.net/npm/@scalar/api-reference"></script>
</body>
</html>
