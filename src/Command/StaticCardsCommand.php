<?php

namespace App\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class StaticCardsCommand extends ContainerCommand
{

	protected function configure()
	{
		$this
		->setName('app:static')
		->setDescription('Generate static card data files for all locales')
		->addArgument('locale', InputArgument::OPTIONAL, 'Only generate this locale')
		;
	}

	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$output->writeln("Generate cards json.");
		$doctrine = $this->getContainer()->get('doctrine');

		$supported_locales = $this->getContainer()->getParameter('supported_locales');
		$only_locale = $input->getArgument('locale');
		if ($only_locale !== null) {
			if (!in_array($only_locale, $supported_locales, true)) {
				$output->writeln("<error>Unsupported locale: $only_locale</error>");
				return 1;
			}
			$supported_locales = [$only_locale];
		}
		foreach($supported_locales as $supported_locale) {
			$doctrine->getRepository(\App\Entity\Card::class)->setDefaultLocale($supported_locale);
			$list_cards = $doctrine->getRepository(\App\Entity\Card::class)->findAll();
			// build the file
			$cards = array();
			/* @var $card \App\Entity\Card */
			foreach($list_cards as $card) {
				$cards[] = $this->getContainer()->get('cards_data')->getCardInfo($card, true, $supported_locale);
			}
			$content = json_encode($cards);
			$webdir = $this->getContainer()->getParameter('app.public_dir');
			file_put_contents($webdir."/cards-all-".$supported_locale.".json", $content);

			$list_cards = $doctrine->getRepository(\App\Entity\Card::class)->findAllWithoutEncounter();
			// build the file
			$cards = array();
			/* @var $card \App\Entity\Card */
			foreach($list_cards as $card) {
				$cards[] = $this->getContainer()->get('cards_data')->getCardInfo($card, true, $supported_locale);
			}
			$content = json_encode($cards);
			$webdir = $this->getContainer()->getParameter('app.public_dir');
			file_put_contents($webdir."/cards-player-".$supported_locale.".json", $content);
		}
		$output->writeln("Done.");

		return 0;
	}

}
