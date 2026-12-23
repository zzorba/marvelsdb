<?php

namespace App\Command;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class UpdatePopularityCommand extends ContainerCommand
{

    public function configure(): void
    {
        $this->setName('app:update-popularity')
             ->setDescription('Recalculates popularity metrics for open decklists.');
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('Updating popularity metrics...');

        $conn = $this->getContainer()->get('doctrine')->getConnection();

        $sql = "UPDATE decklist
                SET pop = (1 + nb_votes) / (1 + DATEDIFF(NOW(), date_creation))
                WHERE next_deck IS NULL";

        $rows = $conn->executeStatement($sql);

        $output->writeln(sprintf('Successfully processed %d records.', $rows));

        return 0;
    }
}
