<?php

namespace App\Tests\Controller;

use App\Entity\Agent;
use App\Entity\Company;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AgentShowTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Agent $agent;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
        $company = (new Company())->setName('Acme');
        $this->agent = (new Agent($company))->setName('Ada')->setTitle('CTO')->setResponsibilities('Architecture')
            ->setInstructions('Be **brief**.')->setAdapter('claude_code');
        $this->em->persist($company);
        $this->em->persist($this->agent);
        $this->em->flush();
    }

    public function testShowsSettingsWithOneFormPerSection(): void
    {
        $crawler = $this->client->request('GET', '/agents/'.$this->agent->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#instructions .view strong', 'brief');
        self::assertCount(0, $crawler->filter('section.editing'));
        self::assertCount(1, $crawler->filter('form[name=agent_profile] #agent_profile_name'));
        self::assertCount(0, $crawler->filter('form[name=agent_profile] #agent_profile_instructions'), 'a section form only holds its own fields');

        $crawler = $this->client->request('GET', '/agents/'.$this->agent->getId().'?edit=profile');
        self::assertSame('profile', $crawler->filter('section.editing')->attr('id'));
    }

    public function testSavingOneSectionLeavesTheOthersAlone(): void
    {
        $crawler = $this->client->request('GET', '/agents/'.$this->agent->getId());
        $form = $crawler->filter('form[name=agent_profile]')->form(['agent_profile[title]' => 'Chief architect']);
        $this->client->submit($form);

        self::assertResponseRedirects('/agents/'.$this->agent->getId().'#profile');
        $this->em->clear();
        $agent = $this->em->find(Agent::class, $this->agent->getId());
        self::assertSame('Chief architect', $agent->getTitle());
        self::assertSame('Be **brief**.', $agent->getInstructions());
        self::assertSame('Architecture', $agent->getResponsibilities());
    }

    public function testInvalidSectionReopensItsFormWithErrors(): void
    {
        $crawler = $this->client->request('GET', '/agents/'.$this->agent->getId());
        $this->client->submit($crawler->filter('form[name=agent_responsibilities]')->form(['agent_responsibilities[responsibilities]' => '']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('section#responsibilities.editing');
        self::assertSelectorTextContains('#responsibilities .view', 'Architecture');
    }

    public function testHumansHaveNoInstructionsOrHarnessSettings(): void
    {
        $this->agent->setAdapter('human');
        $this->em->flush();
        $crawler = $this->client->request('GET', '/agents/'.$this->agent->getId());

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('#instructions, #settings, #skills'));
        $this->client->request('POST', '/agents/'.$this->agent->getId().'/edit/instructions');
        self::assertResponseStatusCodeSame(404);
    }
}
