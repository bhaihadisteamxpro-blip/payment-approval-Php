<?php
// TextMeBot webhook receiver
$data = file_get_contents('php://input');
$json = json_decode($data, true);
file_put_contents('webhook_log.txt', date('Y-m-d H:i:s') . "\n" . print_r($json, true) . "\n\n", FILE_APPEND);
echo 'OK'; 