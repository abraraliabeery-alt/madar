<?php

namespace App\Support;

use Spatie\Browsershot\Browsershot;

class ChromePdf
{
    public static function fromHtml(string $html): Browsershot
    {
        return Browsershot::html($html)
            ->setNodeModulePath(base_path('node_modules'))
            ->setChromePath(config('services.chrome.path', 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe'))
            ->addChromiumArguments(['--no-sandbox', '--disable-setuid-sandbox'])
            ->timeout(180)
            ->setOption('protocolTimeout', 180000)
            ->setOption('waitUntil', 'load')
            ->showBackground();
    }
}
