<?php

namespace AppBundle\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Question\Question;
use Symfony\Bundle\FrameworkBundle\Command\ContainerAwareCommand;

class DisableUserCommand extends ContainerAwareCommand
{
    protected function configure()
    {
        $this
            ->setName('app:user:disable')
            ->setDescription('Disable a user by id or email (set username/email to disabledXXX and set enabled=0)')
            ->addArgument(
                'user_id',
                InputArgument::OPTIONAL,
                'Id of the user to disable'
            )
            ->addArgument(
                'email',
                InputArgument::OPTIONAL,
                'Email of the user to disable'
            )
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $em = $this->getContainer()->get('doctrine')->getManager();

        $userId = $input->getArgument('user_id');
        $email = $input->getArgument('email');

        if (!$userId && !$email) {
            $output->writeln('<error>user_id or email is required</error>');
            return 1;
        }

        $user = null;
        if ($userId) {
            $user = $em->getRepository('AppBundle:User')->find($userId);
        }

        if (!$user && $email) {
            $user = $em->getRepository('AppBundle:User')->findOneBy(array('email' => $email));
        }

        if (!$user) {
            $output->writeln('<error>User not found</error>');
            return Command::FAILURE;
        }

        $output->writeln(sprintf('Found user #%s: %s <%s>', $user->getId(), $user->getUsername(), $user->getEmail()));

        $helper = $this->getHelper('question');
        if (!$helper instanceof QuestionHelper) {
            $output->writeln('<error>QuestionHelper is unavailable</error>');
            return 1;
        }

        $question = new Question('Confirm disable user? (y/n) ', 'n');
        $answer = trim(strtolower($helper->ask($input, $output, $question)));

        if ($answer !== 'y') {
            $output->writeln('<comment>Aborted by user.</comment>');
            return 0;
        }

        $id = $user->getId();
        $disabledBase = 'disabled'.$id;
        $user->setUsername($disabledBase);
        // keep basic valid E-Mail format for safety
        $user->setEmail($disabledBase.'@disabled.local');
        $user->setEnabled(false);

        $em->persist($user);
        $em->flush();

        $output->writeln(sprintf('Disabled user #%s => username=%s, email=%s, enabled=0', $userId, $user->getUsername(), $user->getEmail()));

        return 0;
    }
}
