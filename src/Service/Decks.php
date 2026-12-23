<?php

namespace App\Service;

use Doctrine\ORM\EntityManagerInterface;
use App\Entity\Deck;
use App\Entity\Deckslot;
use Psr\Log\LoggerInterface;
use App\Entity\Deckchange;
use App\Helper\DeckValidationHelper;
use App\Helper\AgendaHelper;

function Uuid() {
	if (function_exists('com_create_guid') === true)
					return trim(com_create_guid(), '{}');

	$data = openssl_random_pseudo_bytes(16);
	$data[6] = chr(ord($data[6]) & 0x0f | 0x40); // set version to 0100
	$data[8] = chr(ord($data[8]) & 0x3f | 0x80); // set bits 6-7 to 10
	return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

class Decks
{
	protected $doctrine;
	protected $deck_validation_helper;
	protected $agenda_helper;
	protected $diff;
	protected $logger;

	public function __construct(EntityManagerInterface $doctrine, DeckValidationHelper $deck_validation_helper, AgendaHelper $agenda_helper, Diff $diff, LoggerInterface $logger)
	{
		$this->doctrine = $doctrine;
		$this->deck_validation_helper = $deck_validation_helper;
		$this->agenda_helper = $agenda_helper;
		$this->diff = $diff;
		$this->logger = $logger;
	}

	public function getByUser($user, $decode_variation = FALSE)
	{
		$decks = $user->getDecks();
		$list = [];
		foreach($decks as $deck) {
			$list[] = $deck->jsonSerialize(false);
		}

		return $list;
	}

	/**
	 *
	 * @param unknown $user
	 * @param Deck $deck
	 * @param unknown $decklist_id
	 * @param unknown $name
	 * @param unknown $faction
	 * @param unknown $description
	 * @param unknown $tags
	 * @param unknown $content
	 * @param unknown $source_deck
	 */
	public function saveDeck($user, $deck, $decklist_id, $name, $faction, $description, $tags, $content, $source_deck, $problem="", $ignored=false)
	{
		$deck_content = [ ];

		if ($decklist_id) {
			$decklist = $this->doctrine->getRepository ( 'App\Entity\Decklist' )->find ( $decklist_id );
			if ($decklist)
				$deck->setParent ( $decklist );
		}
		if (!$deck->getUuid()) {
			$deck->setUuid(Uuid());
		}
		$deck->setName ( $name );
		$deck->setCharacter ( $faction );
		$deck->setDescriptionMd ( $description );
		$deck->setUser ( $user );
		$deck->setMinorVersion( $deck->getMinorVersion() + 1 );
		$cards = [ ];
		/* @var $latestPack \App\Entity\Pack */
		$latestPack = null;
		foreach ( $content as $card_code => $qty ) {
			$card = $this->doctrine->getRepository ( 'App\Entity\Card' )->findOneBy ( array (
					"code" => $card_code
			) );
			if (!$card) {
				continue;
			}
			$pack = $card->getPack ();
			if (! $latestPack) {
				$latestPack = $pack;
			} else {
				if ($latestPack->getPosition () < $pack->getPosition ()) {
					$latestPack = $pack;
				}
			}
			$cards [$card_code] = $card;
		}
		$deck->setLastPack ( $latestPack );
		if (empty ( $tags )) {
			// tags can never be empty. if it is we put faction in
			$tags = [  ];
		}
		if(is_string($tags))
		{
			$tags = preg_split( '/\s+/', $tags );
		}
		$tags = implode(' ', array_unique(array_values($tags)));
		$deck->setTags ( $tags );
		$this->doctrine->persist ( $deck );

		// on the deck content

		if ($source_deck) {
			// compute diff between current content and saved content
			list ( $listings ) = $this->diff->diffContents ( array (
					$content,
					$source_deck->getSlots()->getContent()
			) );
			// remove all change (autosave) since last deck update (changes are sorted)
			$changes = $this->getUnsavedChanges ( $deck );
			foreach ( $changes as $change ) {
				$this->doctrine->remove ( $change );
			}
			$this->doctrine->flush ();
			// save new change unless empty
			if (count ( $listings [0] ) || count ( $listings [1] )) {
				$change = new Deckchange ();
				$change->setDeck ( $deck );
				$change->setVariation ( json_encode ( $listings ) );
				$change->setIsSaved ( TRUE );
				$change->setVersion($deck->getVersion());
				$this->doctrine->persist ( $change );
				$this->doctrine->flush ();
			}
			// copy version
			$deck->setMajorVersion($source_deck->getMajorVersion());
			$deck->setMinorVersion($source_deck->getMinorVersion());

		}
		foreach ( $deck->getSlots () as $slot ) {
			$deck->removeSlot ( $slot );
			$this->doctrine->remove ( $slot );
		}

		foreach ( $content as $card_code => $qty ) {
			$card = $cards [$card_code] ?? null;
			if (!$card) {
				continue;
			}
			$slot = new Deckslot ();
			$slot->setQuantity ( $qty );
			$slot->setCard ( $card );
			$slot->setDeck ( $deck );
			$slot->setIgnoreDeckLimit(0);
			if ($ignored && isset($ignored[$card_code]) && $ignored[$card_code] > 0){
				$slot->setIgnoreDeckLimit($ignored[$card_code]);
			}
			$deck->addSlot ( $slot );
			$deck_content [$card_code] = array (
					'card' => $card,
					'qty' => $qty
			);
		}
		if ($problem){
			$deck->setProblem($problem);
		} else {
			$deck->setProblem($this->deck_validation_helper->findProblem($deck));
			//$deck->setProblem(null);
		}

		return $deck->getId ();
	}

public function upgradeDeck($deck, $xp, $previous_deck, $upgrades, $exiles)
	{

		$deck->setXp ( $xp + $previous_deck->getXpAdjustment());
		$deck->setPreviousDeck ( $previous_deck );
		$deck->setUpgrades ( $upgrades+1 );
		$deck->setDescriptionMd ( $previous_deck->getDescriptionMd() );

		// if any cards exiled, remove them from the deck
		foreach ( $exiles as $exile ) {
			foreach ( $deck->getSlots () as $slot ) {
				if ($slot->getCard()->getCode() == $exile->getCode()){
					if ($slot->getQuantity() <= 1){
						$deck->removeSlot ( $slot );
						$this->doctrine->remove ( $slot );
					} else {
						$slot->setQuantity ( 1 );
					}
					break;
				}
			}
		}

		$previous_deck->setNextDeck($deck);
		$this->doctrine->persist ( $deck );

		return $deck->getId ();
	}


	public function revertDeck($deck)
	{
		$changes = $this->getUnsavedChanges ( $deck );
		foreach ( $changes as $change ) {
			$this->doctrine->remove ( $change );
		}
		$this->doctrine->flush ();
	}

	/**
	 * Delete Deck
	 *
	 * Recursive method to delete previous
	 * versions of a deck
	 *
	 * @param Deck $deck
	 * @param bool $recursive
  */
	public function deleteDeck(Deck $deck, $recursive = false)
	{
		$em = $this->doctrine;
		$previousDeck = $deck->getPreviousDeck();
		if ($previousDeck) {
			$previousDeck->setNextDeck(null);
			$deck->setPreviousDeck(null);
		}

		foreach ($deck->getChildren() as $decklist) {
			$decklist->setParent(null);
		}

		// One version per flush, newest first: see Oauth2Controller::deleteDeck.
		$em->remove($deck);
		$em->flush();

		if ($recursive && $previousDeck) {
			$this->deleteDeck($previousDeck, $recursive);
		}
	}

	public function getUnsavedChanges($deck)
	{
		return $this->doctrine->getRepository ( 'App\Entity\Deckchange' )->findBy ( array (
				'deck' => $deck,
				'isSaved' => FALSE
		) );
	}
}
