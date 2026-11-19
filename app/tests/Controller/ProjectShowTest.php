<?php

namespace App\Tests\Controller;

use App\Entity\Company;
use App\Entity\Project;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ProjectShowTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Project $project;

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
        $this->project = (new Project($company))->setKey('LAUNCH')->setName('Launch')->setDescription('Ship it');
        $this->em->persist($company);
        $this->em->persist($this->project);
        $this->em->flush();
    }

    public function testShowsSettingsWithOneFormPerSection(): void
    {
        $crawler = $this->client->request('GET', '/projects/'.$this->project->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#description .view', 'Ship it');
        self::assertCount(0, $crawler->filter('section.editing'));
        self::assertCount(1, $crawler->filter('form[name=project_details] #project_details_key'));
        self::assertCount(0, $crawler->filter('form[name=project_details] #project_details_permissions'), 'a section form only holds its own fields');

        $crawler = $this->client->request('GET', '/projects/'.$this->project->getId().'?edit=permissions');
        self::assertSame('permissions', $crawler->filter('section.editing')->attr('id'));
    }

    public function testSavingOneSectionLeavesTheOthersAlone(): void
    {
        $crawler = $this->client->request('GET', '/projects/'.$this->project->getId());
        $this->client->submit($crawler->filter('form[name=project_description]')->form(['project_description[description]' => 'Ship it by Friday']));

        self::assertResponseRedirects('/projects/'.$this->project->getId().'#description');
        $this->em->clear();
        $project = $this->em->find(Project::class, $this->project->getId());
        self::assertSame('Ship it by Friday', $project->getDescription());
        self::assertSame('LAUNCH', $project->getKey());
        self::assertSame('Launch', $project->getName());
    }

    public function testRejectedSaveKeepsTheTypedValueInTheFormAndTheStoredOneOnThePage(): void
    {
        $crawler = $this->client->request('GET', '/projects/'.$this->project->getId());
        $crawler = $this->client->submit($crawler->filter('form[name=project_details]')->form(['project_details[key]' => 'bad key!', 'project_details[name]' => '']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('section#details.editing');
        self::assertSame('bad key!', $crawler->filter('#project_details_key')->attr('value'));
        self::assertSelectorTextSame('h1', 'LAUNCH Launch');
        $this->em->clear();
        self::assertSame('LAUNCH', $this->em->find(Project::class, $this->project->getId())->getKey());
    }

    public function testInvalidPermissionsJsonIsRejected(): void
    {
        $crawler = $this->client->request('GET', '/projects/'.$this->project->getId());
        $this->client->submit($crawler->filter('form[name=project_permissions]')->form(['project_permissions[permissions]' => '{nope']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('section#permissions.editing .form-error-message, section#permissions.editing li');
    }
}
