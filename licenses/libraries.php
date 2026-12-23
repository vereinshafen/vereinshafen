<?php

/**
 * Libraries not described by composer.lock; read by bin/third-party.
 *
 * source "importmap": the version must equal the pin in importmap.php.
 * source "copied": copied into the repository (path is the place).
 * source "bundled": part of a Composer package that has its own notice.
 */
return [
    ['name' => '@hotwired/stimulus', 'source' => 'importmap', 'version' => '3.2.2', 'licence' => 'MIT', 'text' => 'licenses/hotwired-stimulus.txt'],
    ['name' => '@hotwired/turbo', 'source' => 'importmap', 'version' => '8.0.23', 'licence' => 'MIT', 'text' => 'licenses/hotwired-turbo.txt'],
    ['name' => 'air-datepicker', 'source' => 'importmap', 'version' => '3.6.0', 'licence' => 'MIT', 'text' => 'licenses/air-datepicker.txt'],
    ['name' => 'Tabler', 'source' => 'copied', 'version' => '1.8.4', 'licence' => 'MIT', 'text' => 'licenses/tabler.txt', 'path' => 'assets/tabler/'],
    ['name' => 'Tabler Icons', 'source' => 'copied', 'version' => '3.61.0', 'licence' => 'MIT', 'text' => 'licenses/tabler-icons.txt', 'path' => 'assets/tabler/icons/'],
    ['name' => 'Jodit', 'source' => 'copied', 'version' => '4.22.3', 'licence' => 'MIT', 'text' => 'assets/jodit/LICENSE.txt', 'path' => 'assets/jodit/'],
    ['name' => 'DejaVu fonts (in dompdf/dompdf)', 'source' => 'bundled', 'version' => '2.37', 'licence' => 'Bitstream-Vera', 'text' => 'licenses/dejavu-fonts.txt', 'path' => 'vendor/dompdf/dompdf/lib/fonts/'],
    ['name' => 'public.htaccess (from symfony/apache-pack)', 'source' => 'copied', 'version' => '1.0', 'licence' => 'MIT', 'text' => 'licenses/symfony-apache-pack.txt', 'path' => 'docker/hosting/public.htaccess'],
];
