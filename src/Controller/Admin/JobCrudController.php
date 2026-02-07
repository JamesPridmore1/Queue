<?php

namespace App\Controller\Admin;

use App\Entity\Job;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ArrayField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\HttpFoundation\Response;

class JobCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Job::class;
    }

    public function configureActions(Actions $actions): Actions
    {
        $restart = Action::new('restart', 'Restart', 'fa fa-redo')
            ->linkToCrudAction('restartJob');

        $start = Action::new('start', 'Start Manual', 'fa fa-play')
            ->linkToCrudAction('startJob');

        $cancel = Action::new('cancel', 'Cancel', 'fa fa-ban')
            ->linkToCrudAction('cancelJob')
            ->setCssClass('text-danger');

        return $actions
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $restart)
            ->add(Crud::PAGE_INDEX, $start)
            ->add(Crud::PAGE_INDEX, $cancel)
            ->add(Crud::PAGE_DETAIL, $restart)
            ->add(Crud::PAGE_DETAIL, $start)
            ->add(Crud::PAGE_DETAIL, $cancel);
    }
    
    public function restartJob(AdminContext $context, EntityManagerInterface $entityManager): Response
    {
        $job = $context->getEntity()->getInstance();
        if ($job instanceof Job) {
            $job->setStatus('waiting');
            $job->setErrorMessage(null);
            $job->setFailedAt(null);
            $job->incrementRetryCount();
            $entityManager->flush();
            $this->addFlash('success', 'Job restarted');
        }
        return $this->redirect($context->getReferrer() ?? $this->generateUrl('admin'));
    }

    public function startJob(AdminContext $context, EntityManagerInterface $entityManager): Response
    {
        $job = $context->getEntity()->getInstance();
        if ($job instanceof Job) {
            $job->setStatus('waiting');
            $entityManager->flush();
            $this->addFlash('success', 'Job started');
        }
        return $this->redirect($context->getReferrer() ?? $this->generateUrl('admin'));
    }

    public function cancelJob(AdminContext $context, EntityManagerInterface $entityManager): Response
    {
        $job = $context->getEntity()->getInstance();
        if ($job instanceof Job) {
            $job->setStatus('cancelled');
            $entityManager->flush();
            $this->addFlash('warning', 'Job cancelled');
        }
        return $this->redirect($context->getReferrer() ?? $this->generateUrl('admin'));
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Job')
            ->setEntityLabelInPlural('Jobs')
            ->setSearchFields(['id', 'queue', 'status', 'uniqueKey'])
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('queue');
        yield ChoiceField::new('type')->setChoices([
            'Automatic' => 'automatic',
            'Chained' => 'chained',
            'Manual Start' => 'manual-start',
        ]);
        yield ChoiceField::new('status')->setChoices([
            'Waiting' => 'waiting',
            'In Process' => 'in_process',
            'Completed' => 'completed',
            'Failed' => 'failed',
            'Cancelled' => 'cancelled',
            'Flagged' => 'flagged_for_attention',
            'Paused' => 'paused',
        ]);
        yield IntegerField::new('priority');
        yield TextField::new('uniqueKey')->hideOnIndex();
        
        yield DateTimeField::new('createdAt')->hideOnForm();
        yield DateTimeField::new('startedAt')->hideOnForm();
        yield DateTimeField::new('completedAt')->hideOnForm();
        yield DateTimeField::new('failedAt')->hideOnForm();
        
        yield ArrayField::new('payload')->hideOnIndex();
        yield ArrayField::new('result')->hideOnIndex();
        yield TextareaField::new('errorMessage')->hideOnIndex();
    }
}
