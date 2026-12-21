<?php

namespace App\Tests\Functional;

use App\Factory\UserFactory;

final class SecurityTest extends AppTestCase
{
    public function testAnonymousVisitorsAreSentToTheLoginPage(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseRedirects('/login');
    }

    public function testLogin(): void
    {
        UserFactory::createOne(['email' => 'user1@helpdesk.test', 'firstName' => 'Nadia', 'lastName' => 'Lambert']);

        $this->login('user1@helpdesk.test', 'password');

        self::assertResponseRedirects('/');
    }

    public function testWrongPasswordIsRefused(): void
    {
        UserFactory::createOne(['email' => 'user1@helpdesk.test']);

        $this->login('user1@helpdesk.test', 'wrong');
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'Identifiants invalides');
    }

    public function testDisabledAccountCannotLogIn(): void
    {
        UserFactory::createOne(['email' => 'old@helpdesk.test', 'isActive' => false]);

        $this->login('old@helpdesk.test', 'password');
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'Ce compte est désactivé');
    }

    private function login(string $email, string $password): void
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm('Se connecter', ['_username' => $email, '_password' => $password]);
    }
}
