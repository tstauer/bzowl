<?php

declare(strict_types=1);

namespace App\Story;

use App\Factory\UserEntityFactory;
use Zenstruck\Foundry\Story;

final class DefaultUsersStory extends Story
{
    public function build(): void
    {
        // 1. Create an admin user with a known password for manual testing
        UserEntityFactory::createOne([
            'username' => 'admin',
            'password' => 'admin',
            'roles' => ['ROLE_ADMIN'],
        ]);

        // 2. Create a standard test user with a known password
        UserEntityFactory::createOne([
            'username' => 'testuser',
            'password' => 'test',
        ]);

        // 3. Create 'ts' test user with a known password
        UserEntityFactory::createOne([
            'bzbbId' => '1194',
            'username' => 'ts',
            'password' => 'test',
        ]);
    }
}
