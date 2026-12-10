<?php
$fixes = [
    '/var/www/vendor/silexlabs/amfphp/Amfphp/Core/Amf/Deserializer.php' => [
        '$this->rawData' . "\n                    " . '{$i + $this->currentByte}' => '$this->rawData[$i + $this->currentByte]',
        '{$i + $this->currentByte}' => '[$i + $this->currentByte]',
    ],
    '/var/www/vendor/qwantix/php-rtmp-client/RtmpMessage.class.php' => [
        '->payload{0}' => '->payload[0]',
    ],
    '/var/www/vendor/qwantix/php-rtmp-client/debug.php' => [
        '$value{$i}' => '$value[$i]',
    ],
];
foreach ($fixes as $file => $map) {
    if (file_exists($file)) {
        file_put_contents($file, strtr(file_get_contents($file), $map));
    }
}
