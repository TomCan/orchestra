<?php

namespace App\Controller;

use App\Application\Tasks;
use App\Entity\Agent;
use App\Entity\AgentStatus;
use App\Entity\Project;
use App\Entity\Task;
use App\Entity\TaskStatus;
use App\Form\ChatMessageType;
use App\Form\ProjectType;
use App\Form\TaskType;
use App\Repository\AgentRepository;
use App\Repository\CompanyRepository;
use App\Repository\ProjectRepository;
use App\Storage\ProjectStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ProjectController extends AbstractController
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly ProjectRepository $projects,
        private readonly AgentRepository $agents,
        private readonly ProjectStorage $files,
        private readonly Tasks $tasks,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/projects', name: 'project_index')]
    public function index(): Response
    {
        $company = $this->companies->current();

        return $company
            ? $this->render('project/index.html.twig', ['projects' => $this->projects->findByCompany($company)])
            : $this->redirectToRoute('company_show');
    }

    #[Route('/projects/new', name: 'project_new')]
    public function new(Request $request): Response
    {
        $company = $this->companies->current() ?? throw $this->createNotFoundException();
        $form = $this->createForm(ProjectType::class, new Project($company))->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $project = $form->getData();
            $this->em->persist($project);
            $this->em->flush();

            return $this->redirectToRoute('project_show', ['id' => $project->getId()]);
        }

        return $this->render('project/form.html.twig', ['form' => $form, 'title' => 'New project']);
    }

    /** Tasks and files, with the project's own settings read-only, each section editable in place. */
    #[Route('/projects/{id}', name: 'project_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Project $project, Request $request): Response
    {
        $forms = $this->sectionForms($project);
        $editing = $request->query->getString('edit');

        return $this->renderShow($project, $forms, isset($forms[$editing]) ? $editing : null);
    }

    #[Route('/projects/{id}/files/{path}', name: 'project_file', requirements: ['id' => '\d+', 'path' => '.+'])]
    public function showFile(Project $project, string $path): Response
    {
        $this->files->has($project, $path) || throw $this->createNotFoundException();

        try {
            $content = $this->files->read($project, $path);
        } catch (\InvalidArgumentException $e) {
            $content = null;
            $error = $e->getMessage();
        }

        return $this->render('project/file.html.twig', ['project' => $project, 'path' => $path, 'content' => $content, 'error' => $error ?? null]);
    }

    #[Route('/projects/{id}/edit/{section}', name: 'project_edit', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function editSection(Project $project, string $section, Request $request): Response
    {
        $forms = $this->sectionForms($project);
        $form = ($forms[$section] ?? throw $this->createNotFoundException())->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->flush();
            $this->addFlash('success', sprintf('%s saved.', ProjectType::SECTIONS[$section]));

            return $this->redirect($this->generateUrl('project_show', ['id' => $project->getId()]).'#'.$section);
        }

        return $this->renderShow($project, $forms, $section, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /** @return array<string, FormInterface> */
    private function sectionForms(Project $project): array
    {
        $forms = [];
        foreach (array_keys(ProjectType::SECTIONS) as $section) {
            $forms[$section] = $this->container->get('form.factory')->createNamed('project_'.$section, ProjectType::class, $project, [
                'section' => $section,
                'action' => $this->generateUrl('project_edit', ['id' => $project->getId(), 'section' => $section]),
            ]);
        }

        return $forms;
    }

    /** @param array<string, FormInterface> $forms */
    private function renderShow(Project $project, array $forms, ?string $editing, int $status = Response::HTTP_OK): Response
    {
        $views = array_map(static fn (FormInterface $f) => $f->createView(), $forms);
        // After a rejected save the form keeps what was typed; the rest of the page shows what is stored.
        $this->em->refresh($project);

        return $this->render('project/show.html.twig', [
            'project' => $project,
            'files' => $this->files->list($project),
            'sections' => ProjectType::SECTIONS,
            'forms' => $views,
            'editing' => $editing,
        ], new Response(status: $status));
    }

    #[Route('/projects/{id}/tasks/new', name: 'task_new', requirements: ['id' => '\d+'])]
    public function newTask(Project $project, Request $request): Response
    {
        $form = $this->taskForm(new Task($project), $project)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Task $data */
            $data = $form->getData();
            $task = $this->tasks->addTask($project, $data->getTitle(), $data->getDescription(), $data->getAssignee(), $data->getStatus(), blockedBy: $data->getBlockedBy()->toArray());

            return $this->redirectToRoute('task_show', ['id' => $task->getId()]);
        }

        return $this->render('project/form.html.twig', ['form' => $form, 'title' => 'New task in '.$project->getName()]);
    }

    #[Route('/tasks/{id}', name: 'task_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function showTask(Task $task, Request $request): Response
    {
        return $this->renderTask($task, $this->taskDetailsForm($task), 'details' === $request->query->getString('edit') ? 'details' : null);
    }

    /** Title and description, edited in place on the task page. */
    #[Route('/tasks/{id}/edit/details', name: 'task_edit', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function editTask(Task $task, Request $request): Response
    {
        $form = $this->taskDetailsForm($task)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->tasks->save($task);
            $this->addFlash('success', 'Task saved.');

            return $this->redirect($this->generateUrl('task_show', ['id' => $task->getId()]).'#details');
        }

        return $this->renderTask($task, $form, 'details', Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function taskDetailsForm(Task $task): FormInterface
    {
        return $this->container->get('form.factory')->createNamed('task_details', TaskType::class, $task, [
            'section' => 'details',
            'action' => $this->generateUrl('task_edit', ['id' => $task->getId()]),
        ]);
    }

    private function renderTask(Task $task, FormInterface $detailsForm, ?string $editing, int $status = Response::HTTP_OK): Response
    {
        $details = $detailsForm->createView();
        // After a rejected save the form keeps what was typed; the rest of the page shows what is stored.
        $this->em->refresh($task);

        $conversation = $task->getConversation();

        return $this->render('project/task.html.twig', [
            'task' => $task,
            'forms' => ['details' => $details],
            'editing' => $editing,
            'artifacts' => $this->files->list($task),
            'assignee_choices' => array_values(array_filter(
                $this->agents->findByCompany($task->getProject()->getCompany()),
                static fn (Agent $a) => AgentStatus::Active === $a->getStatus(),
            )),
            // open tasks of the project that could block this one without making a loop
            'blocker_choices' => array_values(array_filter(
                $task->getProject()->getTasks()->toArray(),
                static fn (Task $t) => $t !== $task && $t->getStatus()->isOpen() && !$task->getBlockedBy()->contains($t) && !$t->dependsOn($task),
            )),
            // tasks of the project this one could become a part of without making a loop
            'parent_choices' => array_values(array_filter(
                $task->getProject()->getTasks()->toArray(),
                static fn (Task $t) => $t !== $task && $t !== $task->getParent() && !$t->isPartOf($task),
            )),
            'conversation' => $conversation,
            'form' => $conversation && TaskStatus::Cancelled !== $task->getStatus() ? $this->createForm(ChatMessageType::class, null, ['action' => $this->generateUrl('conversation_say', ['id' => $conversation->getId()])]) : null,
        ], new Response(status: $status));
    }

    #[Route('/tasks/{id}/artifacts/{path}', name: 'task_artifact', requirements: ['id' => '\d+', 'path' => '.+'])]
    public function showArtifact(Task $task, string $path): Response
    {
        $this->files->has($task, $path) || throw $this->createNotFoundException();

        try {
            $content = $this->files->read($task, $path);
        } catch (\InvalidArgumentException $e) {
            $content = null;
            $error = $e->getMessage();
        }

        return $this->render('project/artifact.html.twig', ['task' => $task, 'path' => $path, 'content' => $content, 'error' => $error ?? null]);
    }

    #[Route('/tasks/{id}/status', name: 'task_status', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function setStatus(Task $task, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('task-status-'.$task->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $status = TaskStatus::tryFrom((string) $request->request->get('status')) ?? throw $this->createNotFoundException();
        $this->tasks->setStatus($task, $status);

        return $this->redirectToRoute('task_show', ['id' => $task->getId()]);
    }

    #[Route('/tasks/{id}/assignee', name: 'task_assign', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function assign(Task $task, Request $request): Response
    {
        $this->checkSidebarToken($task, $request);
        $assignee = null;
        if ('' !== (string) $request->request->get('assignee')) {
            $assignee = $this->agents->find($request->request->getInt('assignee'));
            if (!$assignee || $assignee->getCompany() !== $task->getProject()->getCompany() || AgentStatus::Active !== $assignee->getStatus()) {
                throw $this->createNotFoundException();
            }
        }
        $this->tasks->assign($task, $assignee);

        return $this->redirectToRoute('task_show', ['id' => $task->getId()]);
    }

    #[Route('/tasks/{id}/parent', name: 'task_parent_set', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function setParent(Task $task, Request $request): Response
    {
        $this->checkSidebarToken($task, $request);
        $parentId = $request->request->getInt('parent');
        $parent = $parentId ? ($this->em->getRepository(Task::class)->find($parentId) ?? throw $this->createNotFoundException()) : null;
        try {
            $this->tasks->setParent($task, $parent);
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('task_show', ['id' => $task->getId()]);
    }

    #[Route('/tasks/{id}/blockers', name: 'task_blocker_add', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function addBlocker(Task $task, Request $request): Response
    {
        $this->checkSidebarToken($task, $request);
        $blocker = $this->em->getRepository(Task::class)->find($request->request->getInt('blocker')) ?? throw $this->createNotFoundException();
        try {
            $this->tasks->addBlocker($task, $blocker);
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('task_show', ['id' => $task->getId()]);
    }

    #[Route('/tasks/{id}/blockers/{blocker}/remove', name: 'task_blocker_remove', requirements: ['id' => '\d+', 'blocker' => '\d+'], methods: ['POST'])]
    public function removeBlocker(Task $task, #[MapEntity(id: 'blocker')] Task $blocker, Request $request): Response
    {
        $this->checkSidebarToken($task, $request);
        $this->tasks->removeBlocker($task, $blocker);

        return $this->redirectToRoute('task_show', ['id' => $task->getId()]);
    }

    private function checkSidebarToken(Task $task, Request $request): void
    {
        $this->isCsrfTokenValid('task-sidebar-'.$task->getId(), (string) $request->request->get('_token')) || throw $this->createAccessDeniedException();
    }

    private function taskForm(Task $task, Project $project): FormInterface
    {
        $active = array_values(array_filter(
            $this->agents->findByCompany($project->getCompany()),
            static fn (Agent $a) => AgentStatus::Active === $a->getStatus(),
        ));

        $blockers = array_values(array_filter(
            $project->getTasks()->toArray(),
            static fn (Task $t) => $t !== $task && $t->getStatus()->isOpen(),
        ));

        return $this->createForm(TaskType::class, $task, ['assignee_choices' => $active, 'blocker_choices' => $blockers]);
    }
}
