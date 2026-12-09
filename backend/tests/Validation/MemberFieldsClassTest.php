<?php

namespace App\Tests\Validation;

use App\Entity\Characters;
use App\Validation\MemberFields;
use PHPUnit\Framework\TestCase;

/** Les 20 classes jouables sont acceptées à l'inscription et au changement de classe. */
class MemberFieldsClassTest extends TestCase
{
    public function testBellaphoneIsAPlayableClass(): void
    {
        $this->assertCount(20, Characters::CLASSES);
        $this->assertSame('bellaphone', MemberFields::className('Bellaphone'));
        $this->assertSame('forgelance', MemberFields::className(' forgelance '));
    }

    public function testUnknownClassIsRefused(): void
    {
        $this->assertNull(MemberFields::className('dragoeuf'));
        $this->assertNull(MemberFields::className(null));
    }
}
