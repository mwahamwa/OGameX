<?php

namespace Tests\Unit;

use OGame\Facades\AppUtil;
use PHPUnit\Framework\TestCase;

class NumberFormatTest extends TestCase
{
    /**
     * Test that number formatting works as expected.
     */
    public function testFormatNumberShort(): void
    {
        $this->assertEquals('1,000', AppUtil::formatNumberShort(1000));
        $this->assertEquals('1,0K', AppUtil::formatNumberShort(1001));
        $this->assertEquals('1,1K', AppUtil::formatNumberShort(1150));
        $this->assertEquals('1,5K', AppUtil::formatNumberShort(1500));
        $this->assertEquals('10K', AppUtil::formatNumberShort(10500));
        $this->assertEquals('50K', AppUtil::formatNumberShort(50000));
        $this->assertEquals('125K', AppUtil::formatNumberShort(125500));
        $this->assertEquals('1Mn', AppUtil::formatNumberShort(1000000));
        $this->assertEquals('1Bn', AppUtil::formatNumberShort(1000000000, 'en'));
        $this->assertEquals('1Mrd', AppUtil::formatNumberShort(1000000000, 'fr'));
        $this->assertEquals('1Tr', AppUtil::formatNumberShort(1000000000000, 'en'));
        $this->assertEquals('1B', AppUtil::formatNumberShort(1000000000000, 'fr'));
        $this->assertEquals('1Qa', AppUtil::formatNumberShort(1000000000000000, 'en'));
        $this->assertEquals('1Brd', AppUtil::formatNumberShort(1000000000000000, 'fr'));
    }

    /**
     * Test that number formatting works as expected.
     */
    public function testFormatNumberLong(): void
    {
        $this->assertEquals('2.937Mn', AppUtil::formatNumberLong(2937205));
        $this->assertEquals('2.93Mn', AppUtil::formatNumberLong(2930000));
        $this->assertEquals('2.9Mn', AppUtil::formatNumberLong(2900000));
        $this->assertEquals('2Mn', AppUtil::formatNumberLong(2000000));
        $this->assertEquals('347,598', AppUtil::formatNumberLong(347598));
        $this->assertEquals('1.5Bn', AppUtil::formatNumberLong(1500000000, 'en'));
        $this->assertEquals('1.5Mrd', AppUtil::formatNumberLong(1500000000, 'fr'));
        $this->assertEquals('1.336Tr', AppUtil::formatNumberLong(1336065793971.3, 'en'));
        $this->assertEquals('1.336B', AppUtil::formatNumberLong(1336065793971.3, 'fr'));
        $this->assertEquals('54.809Tr', AppUtil::formatNumberLong(54809437764000, 'en'));
        $this->assertEquals('54.809B', AppUtil::formatNumberLong(54809437764000, 'fr'));
        $this->assertEquals('2Qa', AppUtil::formatNumberLong(2000000000000000, 'en'));
        $this->assertEquals('2Brd', AppUtil::formatNumberLong(2000000000000000, 'fr'));
    }

    /**
     * Test that number formatting works as expected.
     */
    public function testFormatNumber(): void
    {
        $this->assertEquals('2,937,205', AppUtil::formatNumber(2937205));
    }

    /**
     * Test that resource string parsing works as expected.
     */
    public function testParseResourceValue(): void
    {
        // Test k (thousand) variations
        $this->assertEquals(5000, AppUtil::parseResourceValue('5k'));
        $this->assertEquals(5000, AppUtil::parseResourceValue('5K'));
        $this->assertEquals(5500, AppUtil::parseResourceValue('5.5k'));
        $this->assertEquals(5100, AppUtil::parseResourceValue('5.1k'));

        // Test m (million) variations
        $this->assertEquals(1000000, AppUtil::parseResourceValue('1m'));
        $this->assertEquals(1000000, AppUtil::parseResourceValue('1M'));
        $this->assertEquals(1500000, AppUtil::parseResourceValue('1.5m'));
        $this->assertEquals(2300000, AppUtil::parseResourceValue('2.3m'));

        // Test b (billion) variations
        $this->assertEquals(1000000000, AppUtil::parseResourceValue('1b'));
        $this->assertEquals(1000000000, AppUtil::parseResourceValue('1B'));
        $this->assertEquals(1000000000, AppUtil::parseResourceValue('1bn'));
        $this->assertEquals(1000000000, AppUtil::parseResourceValue('1mrd'));
        $this->assertEquals(1500000000, AppUtil::parseResourceValue('1.5b'));
        $this->assertEquals(2500000000, AppUtil::parseResourceValue('2.5b'));

        // Test t (trillion) and higher variations
        $this->assertEquals(1000000000000, AppUtil::parseResourceValue('1t'));
        $this->assertEquals(1500000000000, AppUtil::parseResourceValue('1.5tr'));
        $this->assertEquals(2000000000000000, AppUtil::parseResourceValue('2qa'));
        $this->assertEquals(2000000000000000, AppUtil::parseResourceValue('2brd'));

        // Test plain numbers
        $this->assertEquals(5000, AppUtil::parseResourceValue('5000'));
        $this->assertEquals(5100, AppUtil::parseResourceValue('5100'));

        // Test with spaces (should be trimmed)
        $this->assertEquals(5000, AppUtil::parseResourceValue(' 5k '));

        // Test with commas
        $this->assertEquals(5000, AppUtil::parseResourceValue('5,000'));
        $this->assertEquals(1500000, AppUtil::parseResourceValue('1,500k'));

        // Test null
        $this->assertEquals(0, AppUtil::parseResourceValue(null));
    }
}
