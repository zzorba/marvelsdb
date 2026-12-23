<?php

namespace App\Tests\Service;

use App\Service\CardsData;
use PHPUnit\Framework\TestCase;

final class CardsDataReplaceSymbolsTest extends TestCase
{
    private function replace(?string $text): string
    {
        // replaceSymbols() uses none of the service's dependencies.
        $cardsData = (new \ReflectionClass(CardsData::class))->newInstanceWithoutConstructor();

        return $cardsData->replaceSymbols($text);
    }

    public function testTraitMarkup(): void
    {
        // Same markup as the 3.4 site: traits are bold italic with the card-traits class.
        $this->assertSame(
            'Attach to a <b class="card-traits"><i>Hero</i></b> character.',
            $this->replace('Attach to a [[Hero]] character.'),
        );
    }

    public function testIcons(): void
    {
        $this->assertSame(
            'Spend 1 <span class="icon-energy" title="Energy"></span> resource. <span class="icon-per_hero" title="Per-Hero"></span> <span class="icon-boost" title="Boost"></span>',
            $this->replace('Spend 1 [energy] resource. [per_hero] [boost]'),
        );
    }

    public function testNullAndEmpty(): void
    {
        $this->assertSame('', $this->replace(null));
        $this->assertSame('', $this->replace(''));
    }

    public function testUnknownBracketsStay(): void
    {
        $this->assertSame('[nosuchicon]', $this->replace('[nosuchicon]'));
    }
}
