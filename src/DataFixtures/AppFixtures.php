<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Story\DefaultUsersStory;
use App\Story\DemoDataStory;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class AppFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        DefaultUsersStory::load();
        DemoDataStory::load();

        $manager->flush();
    }
}
