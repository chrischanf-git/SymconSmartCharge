<?php
declare(strict_types=1);
ob_start();
require __DIR__ . '/mock_module.php';
ob_end_clean();
print $dash->GetVisualizationTile();
