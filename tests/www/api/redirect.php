<?php
header('Location: /api/echo-request.php?from=redirect', true, (int)($_GET['code'] ?? 302));
