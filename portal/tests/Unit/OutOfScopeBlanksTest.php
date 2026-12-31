<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OutOfScopeBlanksTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function files(): array
    {
        $files = [];

        foreach (['platform', 'app', 'design', 'consult', 'training', 'event'] as $kind) {
            foreach (['ar', 'en'] as $locale) {
                $files["$kind-$locale"] = ["$kind.$locale"];
            }
        }

        return $files;
    }

    #[DataProvider('files')]
    public function test_the_out_of_scope_part_has_five_numbered_blank_clauses(string $name): void
    {
        $document = json_decode(file_get_contents(__DIR__."/../../resources/contracts/$name.json"), true, 512, JSON_THROW_ON_ERROR);
        $blocks = collect($document['parts'])->firstWhere('key', 'x1')['blocks'];
        $at = collect($blocks)->search(fn (array $block): bool => ($block['key'] ?? '') === 'b3');
        $clauses = array_slice($blocks, $at + 1, 5);

        $this->assertSame('heading', $blocks[$at]['type']);
        $this->assertSame(['1', '2', '3', '4', '5'], array_column($clauses, 'number'));
        $this->assertSame(['clause'], array_values(array_unique(array_column($clauses, 'type'))));
        $this->assertSame('slot', $blocks[$at + 6]['type']);
        $keys = array_filter(array_column($blocks, 'key'));
        $this->assertSame(array_values($keys), array_values(array_unique($keys)));
    }
}
