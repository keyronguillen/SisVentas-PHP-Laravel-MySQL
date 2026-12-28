<?php

namespace Tests\Feature;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SpanishTranslationTest extends TestCase
{
    public function test_every_interface_text_is_translated(): void
    {
        $missing = [];

        foreach ([...File::allFiles(resource_path('views')), ...File::allFiles(app_path())] as $file) {
            preg_match_all("/__\('((?:[^'\\\\]|\\\\.)+)'/", $file->getContents(), $matches);

            foreach ($matches[1] as $key) {
                if (! Lang::hasForLocale(stripslashes($key), 'es')) {
                    $missing[] = $key;
                }
            }
        }

        $this->assertSame([], array_values(array_unique($missing)));
    }

    #[TestWith(['auth'])]
    #[TestWith(['pagination'])]
    #[TestWith(['passwords'])]
    #[TestWith(['validation'])]
    public function test_framework_messages_are_translated(string $group): void
    {
        $english = require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$group}.php");
        $spanish = require lang_path("es/{$group}.php");

        $missing = array_diff(
            array_keys(Arr::dot(Arr::except($english, ['custom', 'attributes']))),
            array_keys(Arr::dot($spanish)),
        );

        $this->assertSame([], array_values($missing));
    }
}
