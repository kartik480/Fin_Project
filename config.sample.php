<?php
// bin/install.php writes config.php for you. Copy this by hand only if you prefer.
return [
    'db' => [
        'dsn'  => 'mysql:host=127.0.0.1;port=3306;dbname=fintrust_india;charset=utf8mb4',
        'user' => 'root',
        'pass' => '',
    ],
    // 32 random bytes, base64. Encrypts stored documents and signs reports.
    // Lose this key and stored documents cannot be opened again.
    'app_key'        => '',
    'storage_dir'    => __DIR__ . '/storage',
    'max_upload_mb'  => 15,
    'retention_days' => 90,
    // Transaction descriptions are removed this many days after the upload. Dates, amounts and balances stay.
    // Leave the line out and nothing is removed.
    'description_days' => 90,
    // Folder holding pdftotext and pdfinfo (Poppler). Blank = look on PATH.
    // Windows example: 'C:/poppler/Library/bin'
    'poppler_dir'    => '',
    // Folder holding tesseract, for scans and photos. Blank = look on PATH. Without it, scans are refused.
    // Windows example: 'C:/Program Files/Tesseract-OCR'
    'tesseract_dir'  => '',
    // Address of ClamAV's service (clamd), such as 'unix:///run/clamav/clamd.ctl' or 'tcp://127.0.0.1:3310'. Keep it on this machine:
    // files are sent to it unencrypted. Blank = no malware scan, which only a development PC may do; under Apache or Nginx uploads are then refused.
    'clamd_address'  => '',
    // Bank account checks with a provider. '' = no provider is called. 'test' = only a test program on this PC. 'sandbox' = the provider's test system:
    // never send real customers there. 'production' = real checks that cost money; it also needs a contract and a second person's approval.
    'provider_mode'  => '',
    // true: a person decides every case. false: a PDF with no warning completes by itself.
    'review_all'     => true,
    // Addresses of your own load balancer or proxy, such as ['10.0.0.0/16']. Leave empty without one: others could then fake their address.
    'trusted_proxies' => [],
];
