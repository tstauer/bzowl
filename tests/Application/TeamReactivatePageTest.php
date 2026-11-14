<?php

declare(strict_types=1);

namespace App\Tests\Application;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Reactivating a team (admins): the button is written in the template, not in
 * the form type, so it says what happens while the form is on its way
 * (components/submit_button.html.twig). The form is still taken without it.
 */
final class TeamReactivatePageTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testTheButtonCarriesItsBusyWordAndTheFieldsAreKept(): void
    {
        $this->client->request('GET', '/login/test/admin1');
        $crawler = $this->client->request('GET', '/teams/reactivate');

        self::assertResponseIsSuccessful();
        $button = $crawler->filter('form[name="team_reactivate"] button[type="submit"]');
        self::assertCount(1, $button);
        self::assertSame('Reactivate team', $button->filter('.btn__label')->text());
        self::assertSame('Reactivating…', $button->filter('.btn__busy')->text());
        self::assertSame(
            'Everything you entered is still here.',
            $crawler->filter('form[name="team_reactivate"] .send-lines')->attr('data-kept'),
        );
        self::assertCount(0, $crawler->filter('[name="team_reactivate[save]"]'));
    }

    public function testTheFormIsTakenWithoutANamedButton(): void
    {
        $this->client->request('GET', '/login/test/admin1');
        $crawler = $this->client->request('GET', '/teams/reactivate');
        $form = $crawler->filter('form[name="team_reactivate"]')->form();

        // An empty choice: the form is taken (the controller then refuses the
        // missing team with "not found"); a form not taken would show again (200).
        $this->client->request('POST', '/teams/reactivate', [
            'team_reactivate' => ['_token' => $form['team_reactivate[_token]']->getValue(), 'team' => '', 'owner' => ''],
        ]);

        self::assertResponseStatusCodeSame(404);
    }
}
