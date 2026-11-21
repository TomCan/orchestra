<?php

namespace App\Tests\Controller;

use App\Entity\Company;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CompanyShowTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    public function testWithoutACompanyLeadsToOnboardingAndOffersManualSetup(): void
    {
        $this->client->request('GET', '/company');
        self::assertResponseRedirects('/onboarding');

        $crawler = $this->client->request('GET', '/company/setup');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Set up your company');
        self::assertCount(1, $crawler->filter('#company_mission'));
        $this->client->request('POST', '/company/edit/mission');
        self::assertResponseStatusCodeSame(404);
    }

    public function testShowsTheCompanyAndSavesOneSectionInPlace(): void
    {
        $this->em->persist((new Company())->setName('Acme')->setMission('Make **anvils**.')->setGoals('Sell more'));
        $this->em->flush();

        $crawler = $this->client->request('GET', '/company');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#mission .view strong', 'anvils');
        self::assertCount(0, $crawler->filter('section.editing'));
        self::assertCount(0, $crawler->filter('form[name=company_goals] #company_goals_mission'), 'a section form only holds its own field');

        $this->client->submit($crawler->filter('form[name=company_goals]')->form(['company_goals[goals]' => 'Sell everywhere']));
        self::assertResponseRedirects('/company#goals');
        $this->em->clear();
        $company = $this->em->getRepository(Company::class)->findOneBy([]);
        self::assertSame('Sell everywhere', $company->getGoals());
        self::assertSame('Make **anvils**.', $company->getMission());
    }

    public function testBlankNameReopensItsSectionWithAnError(): void
    {
        $this->em->persist((new Company())->setName('Acme'));
        $this->em->flush();

        $crawler = $this->client->request('GET', '/company?edit=name');
        self::assertSame('name', $crawler->filter('section.editing')->attr('id'));
        $this->client->submit($crawler->filter('form[name=company_name]')->form(['company_name[name]' => '']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('section#name.editing');
    }
}
