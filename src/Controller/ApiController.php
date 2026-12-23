<?php

namespace App\Controller;

use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use App\Entity\Decklist;
use Symfony\Component\HttpFoundation\Request;
use Doctrine\Common\Collections\Criteria;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use \DateTime;

class ApiController extends BaseController
{

	/**
	 * All the Packs
	 *
	 * Get the description of all the packs as an array of JSON objects.
	 * @param Request $request
	 */
	#[OA\Tag(name: 'Pack')]
	#[OA\Parameter(name: 'jsonp', in: 'query', required: false, description: 'JSONP callback', schema: new OA\Schema(type: 'string'))]
	#[OA\Response(response: 200, description: 'Success')]
	public function listPacksAction(Request $request)
	{
		$locale = $request->getLocale();

		$response = new Response();
		$response->setPublic();
		$response->setMaxAge($this->getParameter('cache_expiration'));
		$response->headers->add(array(
            'Access-Control-Allow-Origin' => '*',
            'Content-Language' => $locale
        ));

		$jsonp = $request->query->get('jsonp');

		$em = $this->getDoctrine()->getManager();
		$list_packs = $em->getRepository(\App\Entity\Pack::class)->findAll();

		// check the last-modified-since header

		$lastModified = NULL;
		/* @var $pack \App\Entity\Pack */
		foreach($list_packs as $pack) {
			if(!$lastModified || $lastModified < $pack->getDateUpdate()) {
				$lastModified = $pack->getDateUpdate();
			}
		}
		$response->setLastModified($lastModified);
		if ($response->isNotModified($request)) {
			return $response;
		}

		// build the response

		// Cards per pack in one COUNT query, instead of loading every card of every
		// pack (~6000 entities) just to count them.
		$card_counts = array();
		foreach ($em->createQuery('SELECT IDENTITY(c.pack) AS pack_id, COUNT(c.id) AS n FROM App\Entity\Card c GROUP BY c.pack')->getArrayResult() as $row) {
			$card_counts[$row['pack_id']] = (int) $row['n'];
		}

		$packs = array();
		/* @var $pack \App\Entity\Pack */
		foreach($list_packs as $pack) {
			$real = $card_counts[$pack->getId()] ?? 0;
			$max = $pack->getSize();
			$packs[] = array(
					"name" => $pack->getName(),
					"code" => $pack->getCode(),
					"position" => $pack->getPosition(),
					"available" => $pack->getDateRelease() ? $pack->getDateRelease()->format('Y-m-d') : '',
					"known" => intval($real),
					"total" => $max,
					"url" => $this->get('router')->generate('cards_list', array('pack_code' => $pack->getCode()), UrlGeneratorInterface::ABSOLUTE_URL),
					"id" => $pack->getId()
			);
		}

		$content = json_encode($packs);
		if(isset($jsonp))
		{
			$content = "$jsonp($content)";
			$response->headers->set('Content-Type', 'application/javascript');
		} else
		{
			$response->headers->set('Content-Type', 'application/json');
		}
		$response->setContent($content);
		return $response;
	}

	/**
	 * One Card
	 *
	 * Get the description of a card as a JSON object.
	 * @param Request $request
	 */
	#[OA\Tag(name: 'Card')]
	#[OA\Parameter(name: 'card_code', in: 'path', required: true, description: 'The code of the card to get, e.g. \'01001\'', schema: new OA\Schema(type: 'string'))]
	#[OA\Parameter(name: 'jsonp', in: 'query', required: false, description: 'JSONP callback', schema: new OA\Schema(type: 'string'))]
	#[OA\Response(response: 200, description: 'Success')]
	public function getCardAction($card_code, Request $request)
	{
		$locale = $request->getLocale();

		$response = new Response();
		$response->setPublic();
		$response->setMaxAge($this->getParameter('cache_expiration'));
		$response->headers->add(array(
			'Access-Control-Allow-Origin' => '*',
			'Content-Language' => $locale
		));
		$jsonp = $request->query->get('jsonp');

		//$card = $this->getDoctrine()->getRepository(\App\Entity\Card::class)->findOneBy(array("code" => $card_code));
		$card = $this->getDoctrine()->getRepository(\App\Entity\Card::class)->findByCode($card_code);
		if (!$card) {
			throw $this->createNotFoundException('No card with code '.$card_code);
		}

		// check the last-modified-since header

		$lastModified = NULL;
		/* @var $card \App\Entity\Card */
		if(!$lastModified || $lastModified < $card->getDateUpdate()) {
			$lastModified = $card->getDateUpdate();
		}
		$response->setLastModified($lastModified);
		if ($response->isNotModified($request)) {
			return $response;
		}

		/* @var $card \App\Entity\Card */
		$card = $this->get('cards_data')->getCardInfo($card, true, "en");

		$content = json_encode($card);
		if(isset($jsonp))
		{
			$content = "$jsonp($content)";
			$response->headers->set('Content-Type', 'application/javascript');
		} else
		{
			$response->headers->set('Content-Type', 'application/json');
		}
		$response->setContent($content);
		return $response;

	}



	/**
	 * One Faq Entry
	 *
	 * Get the faq entry for a given card
	 * @param Request $request
	 */
	#[OA\Tag(name: 'Faq')]
	#[OA\Parameter(name: 'card_code', in: 'path', required: true, description: 'The code of the card to get the faq for, e.g. \'01001\'', schema: new OA\Schema(type: 'string'))]
	#[OA\Parameter(name: 'jsonp', in: 'query', required: false, description: 'JSONP callback', schema: new OA\Schema(type: 'string'))]
	#[OA\Response(response: 200, description: 'Success')]
	public function getFaqAction($card_code, Request $request)
	{

		$response = new Response();
		$response->setPublic();
		$response->setMaxAge($this->getParameter('cache_expiration'));
		$response->headers->add(array('Access-Control-Allow-Origin' => '*'));

		$jsonp = $request->query->get('jsonp');

		$card = $this->getDoctrine()->getRepository(\App\Entity\Card::class)->findOneBy(array("code" => $card_code));
		if (!$card) {
			throw $this->createNotFoundException('No card with code '.$card_code);
		}
		$faqs = $this->get('cards_data')->get_faqs($card);
		// check the last-modified-since header

		$lastModified = NULL;
		/* @var $card \App\Entity\Card */
		if(!$lastModified || $lastModified < $card->getDateUpdate()) {
			$lastModified = $card->getDateUpdate();
		}
		$response->setLastModified($lastModified);
		if ($response->isNotModified($request)) {
			return $response;
		}

		// build the response

		/* @var $card \App\Entity\Card */
		$card = $this->get('cards_data')->getCardInfo($card, true, "en");

		$content = json_encode($faqs);
		if(isset($jsonp))
		{
			$content = "$jsonp($content)";
			$response->headers->set('Content-Type', 'application/javascript');
		} else
		{
			$response->headers->set('Content-Type', 'application/json');
		}
		$response->setContent($content);
		return $response;

	}


	/**
	 * All the Factions
	 *
	 * Get the description of all the factions as an array of JSON objects.
	 * @param Request $request
	 */
	#[OA\Tag(name: 'Faction')]
	#[OA\Parameter(name: 'jsonp', in: 'query', required: false, description: 'JSONP callback', schema: new OA\Schema(type: 'string'))]
	#[OA\Response(response: 200, description: 'Success')]
	public function listFactionsAction(Request $request)
	{
		$locale = $request->getLocale();

		$response = new Response();
		$response->setPublic();
		$response->setMaxAge($this->getParameter('cache_expiration'));
		$response->headers->add(array(
            'Access-Control-Allow-Origin' => '*',
            'Content-Language' => $locale
        ));

		$jsonp = $request->query->get('jsonp');

		$list_factions = $this->getDoctrine()->getRepository(\App\Entity\Faction::class)->findAll();

		// check the last-modified-since header

		$lastModified = NULL;

		$response->setLastModified($lastModified);
		if ($response->isNotModified($request)) {
			return $response;
		}

		// build the response

		$factions = array();
		/* @var $card \App\Entity\Card */
		foreach($list_factions as $faction) {
			$factions[] = $faction->serialize();
		}

		$content = json_encode($factions);
		if(isset($jsonp))
		{
			$content = "$jsonp($content)";
			$response->headers->set('Content-Type', 'application/javascript');
		} else
		{
			$response->headers->set('Content-Type', 'application/json');
		}
		$response->setContent($content);
		return $response;

	}

	/**
	 * All Cards
	 *
	 * Get the description of all the cards as an array of JSON objects.
	 * @param Request $request
	 */
	#[OA\Tag(name: 'Card')]
	#[OA\Parameter(name: 'jsonp', in: 'query', required: false, description: 'JSONP callback', schema: new OA\Schema(type: 'string'))]
	#[OA\Parameter(name: 'encounter', in: 'query', required: false, description: 'Set this to 1 to also get encounter cards', schema: new OA\Schema(type: 'integer'))]
	#[OA\Response(response: 200, description: 'Success')]
	public function listCardsAction(Request $request)
	{
		ini_set('zlib.output_compression', 1);
		$locale = $request->getLocale();

		$response = new Response();
		$response->setPublic();
		$response->setMaxAge($this->getParameter('cache_expiration'));
		$response->headers->add(array(
            'Access-Control-Allow-Origin' => '*',
            'Content-Language' => $locale
        ));

		$jsonp = $request->query->get('jsonp');
		$include_encounter = $request->query->get('encounter');


		if ($include_encounter){
			$file = "cards-all-";
		}else {
			$file = "cards-player-";
		}
		$file .= $locale.".json";

		$webdir = $this->getParameter('app.public_dir');
		$file = $webdir."/".$file;

		if (file_exists($file)) {
			$date = new \DateTime();
			$lastModified = $date->setTimestamp(filemtime($file));
			$response->setLastModified($lastModified);
			if ($response->isNotModified($request)) {
				return $response;
			}
			$content = file_get_contents($file);
		} else {

			if ($include_encounter){
				$list_cards = $this->getDoctrine()->getRepository(\App\Entity\Card::class)->findAll();
			}else {
				$list_cards = $this->getDoctrine()->getRepository(\App\Entity\Card::class)->findAllWithoutEncounter();
			}

			// check the last-modified-since header

			$lastModified = NULL;
			/* @var $card \App\Entity\Card */
			foreach($list_cards as $card) {
				if(!$lastModified || $lastModified < $card->getDateUpdate()) {
					$lastModified = $card->getDateUpdate();
				}
			}
			$response->setLastModified($lastModified);
			if ($response->isNotModified($request)) {
				return $response;
			}

			// build the response

			$cards = array();
			/* @var $card \App\Entity\Card */
			foreach($list_cards as $card) {
				$cards[] = $this->get('cards_data')->getCardInfo($card, true, "en");
			}

			$content = json_encode($cards);
		}
		if(isset($jsonp))
		{
			$content = "$jsonp($content)";
			$response->headers->set('Content-Type', 'application/javascript');
		} else
		{
			$response->headers->set('Content-Type', 'application/json');
		}
		$response->setContent($content);

		// Check if the client browser supports GZIP compression
		if (strpos($request->headers->get('Accept-Encoding'), 'gzip') !== false && !headers_sent()) {
				// Compress the string output
				$compressedContent = gzencode($response->getContent(), 9);
				$response->setContent($compressedContent);

				// Explicitly set the headers so the client knows it is GZIP encoded
				$response->headers->set('Content-Encoding', 'gzip');
				$response->headers->set('Content-Length', strlen($compressedContent));
		}

		return $response;

	}


	/**
	 * All the Cards from One Pack
	 *
	 * Get the description of all the card from a pack, as an array of JSON objects.
	 * @param Request $request
	 */
	#[OA\Tag(name: 'Card')]
	#[OA\Parameter(name: 'pack_code', in: 'path', required: true, description: 'The code of the pack to get the cards from, e.g. \'Core\'', schema: new OA\Schema(type: 'string'))]
	#[OA\Parameter(name: 'jsonp', in: 'query', required: false, description: 'JSONP callback', schema: new OA\Schema(type: 'string'))]
	#[OA\Response(response: 200, description: 'Success')]
	public function listCardsByPackAction($pack_code, Request $request)
	{
		$response = new Response();
		$response->setPublic();
		$response->setMaxAge($this->getParameter('cache_expiration'));
		$response->headers->add(array('Access-Control-Allow-Origin' => '*'));

		$jsonp = $request->query->get('jsonp');

		$format = $request->getRequestFormat();
		if($format !== 'json') {
			$response->setContent($request->getRequestFormat() . ' format not supported. Only json is supported.');
			return $response;
		}

		$pack = $this->getDoctrine()->getRepository(\App\Entity\Pack::class)->findOneBy(array('code' => $pack_code));
		if(!$pack) die();

		$conditions = $this->get('cards_data')->syntax("e:$pack_code");
		$this->get('cards_data')->validateConditions($conditions);
		$query = $this->get('cards_data')->buildQueryFromConditions($conditions);

		$cards = array();
		$last_modified = null;
		if($query && $rows = $this->get('cards_data')->get_search_rows($conditions, "set", false, true))
		{
			for($rowindex = 0; $rowindex < count($rows); $rowindex++) {
				if(empty($last_modified) || $last_modified < $rows[$rowindex]->getDateUpdate()) $last_modified = $rows[$rowindex]->getDateUpdate();
			}
			$response->setLastModified($last_modified);
			if ($response->isNotModified($request)) {
				return $response;
			}
			for($rowindex = 0; $rowindex < count($rows); $rowindex++) {
				$card = $this->get('cards_data')->getCardInfo($rows[$rowindex], true, "en");
				$cards[] = $card;
			}
		}

		$content = json_encode($cards);
		if(isset($jsonp))
		{
			$content = "$jsonp($content)";
			$response->headers->set('Content-Type', 'application/javascript');
		} else
		{
			$response->headers->set('Content-Type', 'application/json');
		}
		$response->setContent($content);

		return $response;
	}


	/**
	 * One Decklist
	 *
	 * Get the description of a decklist as a JSON object.
	 * @param Request $request
	 */
	#[OA\Tag(name: 'Decklist')]
	#[OA\Parameter(name: 'decklist_id', in: 'path', required: true, description: 'The numeric identifier of the decklist', schema: new OA\Schema(type: 'integer'))]
	#[OA\Parameter(name: 'jsonp', in: 'query', required: false, description: 'JSONP callback', schema: new OA\Schema(type: 'string'))]
	#[OA\Response(response: 200, description: 'Success')]
	public function getDecklistAction($decklist_id, Request $request)
	{
		$response = new Response();
		$response->setPublic();
		$response->setMaxAge($this->getParameter('cache_expiration'));
		$response->headers->add(array('Access-Control-Allow-Origin' => '*'));

		$jsonp = $request->query->get('jsonp');

		$format = $request->getRequestFormat();
		if($format !== 'json') {
			$response->setContent($request->getRequestFormat() . ' format not supported. Only json is supported.');
			return $response;
		}

		/* @var $decklist \App\Entity\Decklist */
		$decklist = $this->getDoctrine()->getRepository(\App\Entity\Decklist::class)->find($decklist_id);
		if(!$decklist) die();

		$response->setLastModified($decklist->getDateUpdate());
		if ($response->isNotModified($request)) {
			return $response;
		}

		$content = json_encode($decklist);

		if (isset($jsonp)) {
			$content = "$jsonp($content)";
			$response->headers->set('Content-Type', 'application/javascript');
		} else {
			$response->headers->set('Content-Type', 'application/json');
		}

		$response->setContent($content);
		return $response;

	}

	/**
	 * All the Decklists from One Day
	 *
	 * Get the description of all the decklists published at a given date, as an array of JSON objects.
	 * @param Request $request
	 */
	#[OA\Tag(name: 'Decklist')]
	#[OA\Parameter(name: 'date', in: 'path', required: true, description: 'The date, format \'Y-m-d\'', schema: new OA\Schema(type: 'string'))]
	#[OA\Parameter(name: 'jsonp', in: 'query', required: false, description: 'JSONP callback', schema: new OA\Schema(type: 'string'))]
	#[OA\Response(response: 200, description: 'Success')]
	public function listDecklistsByDateAction($date, Request $request)
	{
		$response = new Response();
		$response->setPublic();
		$response->setMaxAge($this->getParameter('cache_expiration'));
		$response->headers->add(array('Access-Control-Allow-Origin' => '*'));

		$jsonp = $request->query->get('jsonp');

		$format = $request->getRequestFormat();
		if($format !== 'json') {
			$response->setContent($request->getRequestFormat() . ' format not supported. Only json is supported.');
			return $response;
		}

		$start = \DateTime::createFromFormat('Y-m-d', $date);
		$start->setTime(0, 0, 0);
		$end = clone $start;
		$end->add(new \DateInterval("P1D"));

		$expr = Criteria::expr();
		$criteria = Criteria::create();
		$criteria->where($expr->gte('dateCreation', $start));
		$criteria->andWhere($expr->lt('dateCreation', $end));

		/* @var $decklists \Doctrine\Common\Collections\ArrayCollection */
		$decklists = $this->getDoctrine()->getRepository(\App\Entity\Decklist::class)->matching($criteria);
		if(!$decklists) die();

		$dateUpdates = $decklists->map(function ($decklist) {
			return $decklist->getDateUpdate();
		})->toArray();

		$response->setLastModified($dateUpdates ? max($dateUpdates) : null);
		if ($response->isNotModified($request)) {
			return $response;
		}

		$content = json_encode($decklists->toArray());

		if (isset($jsonp)) {
			$content = "$jsonp($content)";
			$response->headers->set('Content-Type', 'application/javascript');
		} else {
			$response->headers->set('Content-Type', 'application/json');
		}

		$response->setContent($content);
		return $response;

	}


	/**
	 * Popular Decklists
	 *
	 * Get the description of all the popular decklists as an array of JSON objects.
	 * @param Request $request
	 */
	#[OA\Tag(name: 'Decklist')]
	#[OA\Parameter(name: 'jsonp', in: 'query', required: false, description: 'JSONP callback', schema: new OA\Schema(type: 'string'))]
	#[OA\Response(response: 200, description: 'Success')]
	public function getPopularDecklistsAction(Request $request)
	{
		$response = new Response();
		$response->setPublic();
		$response->setMaxAge($this->getParameter('cache_expiration'));
		$response->headers->add(array('Access-Control-Allow-Origin' => '*'));

		$jsonp = $request->query->get('jsonp');

		$format = $request->getRequestFormat();
		if($format !== 'json') {
			$response->setContent($request->getRequestFormat() . ' format not supported. Only json is supported.');
			return $response;
		}

		/**
		* @var $decklist_manager DecklistManager
		*/
		$decklist_manager = $this->get('decklist_manager');
		$decklist_manager->setLimit(50);

		$typeNames = [];
		foreach($this->getDoctrine()->getRepository(\App\Entity\Type::class)->findAll() as $type) {
			$typeNames[$type->getCode()] = $type->getName();
		}

		$decklists_by_popular = [];
		$decklists_by_recent = [];
		$decklists_by_hero = [];
		$dupe_deck_list = [];

		$factions = $this->getDoctrine()->getRepository(\App\Entity\Faction::class)->findBy(['isPrimary' => true], ['code' => 'ASC']);

		$type = $this->getDoctrine()->getRepository(\App\Entity\Type::class)->findOneBy(['code' => 'hero'], ['id' => 'DESC']);
		$cards = $this->getDoctrine()->getRepository(\App\Entity\Card::class)->findBy(['type' => $type], ['id' => 'ASC']);

		$date1 = strtotime('2026-12-07'); // same week as DefaultController's spotlight
		$date2 = time();

		$year1 = date('Y', $date1);
		$year2 = date('Y', $date2);

		$month1 = date('m', $date1);
		$month2 = date('m', $date2);

		// $diff = (($year2 - $year1) * 12) + ($month2 - $month1);
		$diff = $date2 - $date1;
		$weeks_since = ($diff / (60 * 60 * 24 * 7));
		if ($weeks_since >= 0 && $weeks_since < count($cards)) {
			$card = $cards[$weeks_since];
			if (!$card->getMeta()) {
				$card = $cards[$weeks_since - 1];
			}
			if (!$card->getMeta()) {
				$card = $cards[$weeks_since - 2];
			}
		} else {
			throw new \Exception("Ran out of heroes for spotlight.");
		}

		$paginator = $decklist_manager->findDecklistsByHero($card, true);
		$iterator = $paginator->getIterator();
		$userCheck = [];
		while($iterator->valid() && count($decklists_by_hero) < 10)
		{
			$decklist = $iterator->current();
			if (!isset($userCheck[$decklist->getUser()->getId()])){
				$decklists_by_hero[] = ['hero_meta' => json_decode($decklist->getCharacter()->getMeta()), 'faction' => $decklist->getCharacter()->getFaction(), 'decklist' => $decklist, 'meta' => json_decode($decklist->getMeta()) ];
				$userCheck[$decklist->getUser()->getId()] = true;
				$dupe_deck_list[$decklist->getId()] = true;
			}
			$iterator->next();
		}

		$paginator = $decklist_manager->findDecklistsByTrending();
		$iterator = $paginator->getIterator();
		while($iterator->valid() && count($decklists_by_popular) < 8)
		{
			$decklist = $iterator->current();
			if ($decklist->getCharacter()->getCode() != $card->getCode() && !isset($dupe_deck_list[$decklist->getId()])) {
				$decklists_by_popular[] = ['hero_meta' => json_decode($decklist->getCharacter()->getMeta()), 'faction' => $decklist->getCharacter()->getFaction(), 'decklist' => $decklist, 'meta' => json_decode($decklist->getMeta()) ];
				$dupe_deck_list[$decklist->getId()] = true;
			}
			$iterator->next();
		}
		$paginator = $decklist_manager->findDecklistsByAge(true);
		$iterator = $paginator->getIterator();
		$userCheck = [];
		while($iterator->valid() && count($decklists_by_recent) < 8)
		{
			$decklist = $iterator->current();
			if (!isset($userCheck[$decklist->getUser()->getId()])){
				if ($decklist->getCharacter()->getCode() != $card->getCode() && !isset($dupe_deck_list[$decklist->getId()])) {
					$decklists_by_recent[] = ['hero_meta' => json_decode($decklist->getCharacter()->getMeta()), 'faction' => $decklist->getCharacter()->getFaction(), 'decklist' => $decklist, 'meta' => json_decode($decklist->getMeta()) ];
					$userCheck[$decklist->getUser()->getId()] = true;
					$dupe_deck_list[$decklist->getId()] = true;
				}
			}
			$iterator->next();
		}

		$content = json_encode($decklists_by_popular);

		if (isset($jsonp)) {
			$content = "$jsonp($content)";
			$response->headers->set('Content-Type', 'application/javascript');
		} else {
			$response->headers->set('Content-Type', 'application/json');
		}

		$response->setContent($content);
		return $response;

	}

	/**
	 * Load One Deck
	 *
	 * Get the description of one public Deck
	 * @param Request $request
	 */
	#[OA\Tag(name: 'Deck')]
	#[OA\Parameter(name: 'deck_id', in: 'path', required: true, description: 'The numeric identifier of the deck', schema: new OA\Schema(type: 'integer'))]
	#[OA\Parameter(name: 'jsonp', in: 'query', required: false, description: 'JSONP callback', schema: new OA\Schema(type: 'string'))]
	#[OA\Response(response: 200, description: 'Success')]
	public function getPublicDeckAction($deck_id, Request $request)
	{
		$response = new Response();
		$response->headers->add(array('Access-Control-Allow-Origin' => '*'));

		/* @var $deck \App\Entity\Deck */
		$deck = $this->getDoctrine()->getRepository(\App\Entity\Deck::class)->find($deck_id);

		if(!$deck || !$deck->getUser() || !$deck->getUser()->getIsShareDecks()) {
			throw $this->createAccessDeniedException("Access denied to this object.");
		}

		$response->setLastModified($deck->getDateUpdate());
		if ($response->isNotModified($request)) {
			return $response;
		}

		$deck->setUser(null);

		$content = json_encode($deck);

		$response->headers->set('Content-Type', 'application/json');
		$response->setContent($content);
		return $response;
	}
}
