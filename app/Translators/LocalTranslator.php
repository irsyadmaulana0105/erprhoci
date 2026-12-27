<?php

namespace App\Translators;

use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use Wallo\Transmatic\Contracts\Translator;

/**
 * Dipakai saat kredensial AWS tidak ada: teks yang belum diterjemahkan tampil apa adanya.
 */
class LocalTranslator implements Translator
{
    public function translate(string $text, string $from, string $to): PromiseInterface
    {
        return Create::promiseFor($text);
    }

    public function setTimeout(int $seconds): void {}
}
