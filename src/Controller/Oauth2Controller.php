<?php

namespace App\Controller;

use Nelmio\ApiDocBundle\Attribute\Security;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Request;
use App\Entity\Deck;
use App\Entity\Deckslot;
use Symfony\Component\HttpFoundation\JsonResponse;

#[Security(name: 'oauth2', scopes: ['decks'])]
class Oauth2Controller extends BaseController
{
	/**
	 * All the Decks
	 *
	 * Get the description of all the Decks of the authenticated user
	 * @param Request $request
	 */
	#[OA\Tag(name: 'Deck')]
	#[OA\Response(response: 200, description: 'Success')]
	public function listDecksAction(Request $request)
	{
		$response = new Response();
		$response->headers->add(array('Access-Control-Allow-Origin' => '*'));

		/* @var $decks \App\Entity\Deck[] */
		$decks = $this->getDoctrine()->getRepository(\App\Entity\Deck::class)->findBy(['user' => $this->getUser()]);

		$dateUpdates = array_map(function ($deck) {
			return $deck->getDateUpdate();
		}, $decks);

		$response->setLastModified(max($dateUpdates));
		if ($response->isNotModified($request)) {
			return $response;
		}

		$content = json_encode($decks);

		$response->headers->set('Content-Type', 'application/json');
		$response->setContent($content);
		return $response;
	}


	/**
	 * Load One Deck
	 *
	 * Get the description of one Deck of the authenticated user
	 * @param Request $request
	 */
	#[OA\Tag(name: 'Deck')]
	#[OA\Parameter(name: 'id', in: 'path', required: true, description: 'The numeric identifier of the Deck to load', schema: new OA\Schema(type: 'integer'))]
	#[OA\Response(response: 200, description: 'Success')]
	public function loadDeckAction($id)
	{
		$response = new Response();
		$response->headers->add(array('Access-Control-Allow-Origin' => '*'));

		/* @var $deck \App\Entity\Deck */
		$deck = $this->getDoctrine()->getRepository(\App\Entity\Deck::class)->find($id);
		if (!$deck) {
			throw $this->createNotFoundException('Deck not found.');
		}

		if($deck->getUser()->getId() !== $this->getUser()->getId() &&
			!$deck->getUser()->getIsShareDecks()) {
			throw $this->createAccessDeniedException("Access denied to this object.");
		}


		$content = json_encode($deck);

		$response->headers->set('Content-Type', 'application/json');
		$response->setContent($content);
		return $response;
	}

	/**
	 * Create a New Deck
	 *
	 * Create a new deck for the authenticated user.
	 * A hero is required, and the deck will be created empty with only
	 * the 'required' cards for that hero.
	 * If successful, id of new Deck is in the msg.
	 * @param Request $request
	 */
	#[OA\Tag(name: 'Deck')]
	#[OA\RequestBody(content: new OA\MediaType(mediaType: 'application/x-www-form-urlencoded', schema: new OA\Schema(required: ['hero'], properties: [new OA\Property(property: 'hero', type: 'string', description: 'Code of the hero card.'), new OA\Property(property: 'name', type: 'string', description: 'Name of the Deck. A default name will be generated if it is not specified.'), new OA\Property(property: 'meta', type: 'string', description: 'JSON formatted meta data')])))]
	#[OA\Response(response: 200, description: 'Success')]
	public function newDeckAction(Request $request)
	{
		/* @var $em \Doctrine\ORM\EntityManager */
		$em = $this->getDoctrine()->getManager();

		$hero = false;
		$hero_code = \App\Util\LegacyFilter::sanitizeString($request->get('hero'), false);
		if ($hero_code && $card = $em->getRepository(\App\Entity\Card::class)->findOneBy(["code" => $hero_code])){
			$hero = $card = $em->getRepository(\App\Entity\Card::class)->findOneBy(["code" => $hero_code]);
		}

		if (!$hero) {
			return new JsonResponse([
				'success' => FALSE,
				'msg' => "hero is required to build a new deck."
			]);
		}

		$tags = [ $hero->getFaction()->getCode() ];
		$cards_to_add = [];

		// Parse deck requirements and pre-fill deck with needed cards
		if ($hero->getDeckRequirements()){
			$deck_requirements = $this->get('deck_validation_helper')->parseReqString($hero->getDeckRequirements());
			if (isset($deck_requirements['card']) && $deck_requirements['card']){
				foreach($deck_requirements['card'] as $card_code => $alternates){
					if ($card_code){
						$card_to_add = $em->getRepository(\App\Entity\Card::class)->findOneBy(array("code" => $card_code));
						if ($card_to_add){
							$cards_to_add[] = $card_to_add;
						}
					}
				}
			}

			// add random deck requirements here
			// should add a flag so the user can choose to add these or not
			if (isset($deck_requirements['random']) && $deck_requirements['random']){
				foreach($deck_requirements['random'] as $random){
					if (isset($random['target']) && $random['target']){
						if ($random['target'] === "subtype"){
							$subtype = $em->getRepository(\App\Entity\Subtype::class)->findOneBy(array("code" => $random['value']));
							//$valid_targets = $em->getRepository(\App\Entity\Card::class)->findBy(array("subtype" => $subtype->getId() ));
							$valid_targets = $em->getRepository(\App\Entity\Card::class)->findBy(array("name" => "Random Basic Weakness" ));
							//print_r($subtype->getId());
							if ($valid_targets){
								$key = array_rand($valid_targets);
								// should disable adding random weakness
								$cards_to_add[] = $valid_targets[$key];
							}
						}
					}
				}
			}
		}

		$pack = $hero->getPack();
		$name = \App\Util\LegacyFilter::sanitizeString($request->get('name'), false);
		if(!$name) {
			// Set a default name if one was not provided.
			$name = sprintf("%s", $hero->getName());
		}

		$meta = \App\Util\LegacyFilter::sanitizeString($request->get('meta', ""), false);
		$meta_json = "";
		if ($meta){
			// if meta is set, we only allow valid json
			try {
				$meta_json = json_decode($meta);
			} catch (Exception $e){
				$meta_json = "";
			}
			if (!$meta_json){
				$meta_json = "";
			}
		}

		$deck = new Deck();
		// Make most of these fields empty by default, they can be set later.
		$deck->setDescriptionMd("");
		$deck->setCharacter($hero);
		$deck->setLastPack($pack);
		$deck->setName($name);
		if ($meta_json){
			$deck->setMeta($meta);
		} else {
			$deck->setMeta("");
		}
		$deck->setProblem('too_few_cards');
		$deck->setTags(join(' ', array_unique($tags)));
		$deck->setUser($this->getUser());

		foreach ( $cards_to_add as $card) {
			$slot = new Deckslot ();
			$slot->setQuantity ( $card->getDeckLimit() );
			$slot->setCard ( $card );
			$slot->setDeck ( $deck );
			$slot->setIgnoreDeckLimit (0);
			$deck->addSlot ( $slot );
		}
		$em->persist($deck);
		$em->flush();

		// Return a successful deck with just the required cards.
		return new JsonResponse([
				'success' => TRUE,
				'msg' => $deck->getId()
		]);
	}

	/**
	 * Save One Deck
	 *
	 * Save one Deck of the authenticated user. The parameters are the same as in the response to the load method, but only a few are writable.
	 * So you can parse the result from the load, change a few values, then send the object as the param of an ajax request.
	 * If successful, id of Deck is in the msg
	 * @param Request $request
	 */
	#[OA\Tag(name: 'Deck')]
	#[OA\Parameter(name: 'id', in: 'path', required: true, description: 'The numeric identifier of the Deck to update.', schema: new OA\Schema(type: 'integer'))]
	#[OA\RequestBody(content: new OA\MediaType(mediaType: 'application/x-www-form-urlencoded', schema: new OA\Schema(required: ['slots', 'problem'], properties: [new OA\Property(property: 'name', type: 'string', description: 'Name of the Deck if a change is needed.'), new OA\Property(property: 'decklist_id', type: 'integer', description: 'Identifier of the Decklist from which the Deck is copied'), new OA\Property(property: 'description_md', type: 'string', description: 'Description of the Decklist in Markdown'), new OA\Property(property: 'tags', type: 'string', description: 'Space-separated list of tags'), new OA\Property(property: 'slots', type: 'string', description: 'Content of the Decklist as a JSON object'), new OA\Property(property: 'problem', type: 'string', description: 'A short code description of the problem with the provided slots, if one exists. Must be one of: too_few_cards,too_many_cards,invalid_cards,hero'), new OA\Property(property: 'meta', type: 'string', description: 'JSON formatted meta data')])))]
	#[OA\Response(response: 200, description: 'Success')]
	public function saveDeckAction($id, Request $request)
	{
		/* @var $deck \App\Entity\Deck */
		$em = $this->getDoctrine()->getManager();

		if(!$id) {
			return new JsonResponse([
				'success' => FALSE,
				'msg' => 'id of deck is required.'
			]);
		}

		// A deck ID was provided, so we lookup the deck that is being modified.
		$deck = $this->getDoctrine()->getRepository(\App\Entity\Deck::class)->find($id);
		if (!$deck) {
			return new JsonResponse([
				'success' => FALSE,
				'msg' => 'The deck could not be found'
			], 404);
		}
		if($deck->getUser()->getId() !== $this->getUser()->getId()) {
			return new JsonResponse([
				'success' => FALSE,
				'msg' => 'You are not allowed to edit this deck, you are not the owner.'
			]);
		}
		if ($deck->getNextDeck()) {
			return new JsonResponse([
				'success' => FALSE,
				'msg' => 'Deck is locked.'
			]);
		}

		// Don't allow hero to be changed when 'editing' a deck.
		// Seems unnecessary and is bound to break something.
		$hero = $deck->getCharacter();
		if (!$hero) {
			return new JsonResponse([
				'success' => FALSE,
				'msg' => "Hero code invalid"
			]);
		}

		$meta = \App\Util\LegacyFilter::sanitizeString($request->get('meta', ""), false);
		$meta_json = "";

		if ($meta){
			// if meta is set, we only allow valid json
			try {
				$meta_json = json_decode($meta);
				if ($meta_json && isset($meta_json->aspect)) {
					if ($meta_json->aspect == "leadership" || $meta_json->aspect == "protection" || $meta_json->aspect == "justice" || $meta_json->aspect == "aggression" || $meta_json->aspect == "pool") {

					} else {
						return false;
					}
				}
			} catch (Exception $e){
				$meta_json = "";
			}
			if (!$meta_json){
				$meta_json = "";
			}
		}

		// Slots is the one required parameter.
		$slots = (array) json_decode($request->get('slots'));
		if (!count($slots)) {
			return new JsonResponse([
					'success' => FALSE,
					'msg' => "Slots missing"
			]);
		}

		foreach($slots as $card_code => $qty) {
			// type-juggling means codes that don't start with 0 become integers
			if((!is_string($card_code) && !is_integer($card_code)) || !is_integer($qty)) {
				return new JsonResponse([
						'success' => FALSE,
						'msg' => "Slots invalid"
				]);
			}
		}

		$ignored = false;
		if ($request->get('ignored')){
			$ignored_array = (array) json_decode($request->get('ignored'));
			if (count($ignored_array)) {
				$ignored = $ignored_array;
				foreach($ignored as $card_code => $qty) {
					// type-juggling means codes that don't start with 0 become integers
					if((!is_string($card_code) && !is_integer($card_code)) || !is_integer($qty)) {
						return new JsonResponse([
								'success' => FALSE,
								'msg' => "Ignored slots invalid"
						]);
					}
				}
			}
		}

		// We expect all requests to include problem.
		$problem = \App\Util\LegacyFilter::sanitizeString($request->get('problem'), false);
		if (!empty($problem) && !in_array($problem, [
			'too_few_cards',
			'too_many_cards',
			'invalid_cards',
			'hero'], true)) {
			return new JsonResponse([
					'success' => FALSE,
					'msg' => "Invalid problem"
			]);
		}

		$name = \App\Util\LegacyFilter::sanitizeString($request->get('name'), false);
		if(!$name) {
			if ($deck->getName()) {
				$name = $deck->getName();
			} else {
				return new JsonResponse([
						'success' => FALSE,
						'msg' => "Name missing"
				]);
			}
		}

		$decklist_id = filter_var($request->get('decklist_id'), FILTER_SANITIZE_NUMBER_INT);
		if (!$decklist_id && $deck->getParent()) {
			// Don't override the parent if this deck was copied and a param was not specified.
			$decklist_id = $deck->getParent();
		}

		$description = trim($request->get('description_md'));
		if (!$description && $deck->getDescriptionMd()) {
			// Leave description alone if it was not specified (or was blank?).
			$description = $deck->getDescriptionMd();
		}

		$tags = \App\Util\LegacyFilter::sanitizeString($request->get('tags'), false);
		if (!$tags && $deck->getTags()) {
			// Leave tags alone if they were blank.
			$tags = $deck->getTags();
		}

		// Save the deck.
		$this->get('decks')->saveDeck($this->getUser(), $deck, $decklist_id, $name, $hero, $description, $tags, $slots, $deck , $problem, $ignored);
		if ($meta_json) {
			$deck->setMeta($meta);
		}

		// xp_spent is only read/set if there was a previousDeck.
		if ($deck->getPreviousDeck()) {
			if ($request->get('xp_spent') !== null) {
				$xp_spent = filter_var($request->get('xp_spent'), FILTER_SANITIZE_NUMBER_INT);
				$deck->setXpSpent($xp_spent);
			}
			if ($request->get('xp_adjustment') !== null) {
				$xp_adjustment = filter_var($request->get('xp_adjustment'), FILTER_SANITIZE_NUMBER_INT);
				$deck->setXpAdjustment($xp_adjustment);
			}
		}

		// Actually flush the database edits.
		$em->flush();

		return new JsonResponse([
				'success' => TRUE,
				'msg' => $deck->getId()
		]);
	}

    /**
     * Delete One Deck
     *
     * Delete the latest version of a Deck of the authenticated user.
     * @param int     $id
     * @param Request $request
     * @return JsonResponse
     */
    #[OA\Tag(name: 'Deck')]
    #[OA\Parameter(name: 'id', in: 'path', required: true, description: 'The numeric identifier of the Deck to delete.', schema: new OA\Schema(type: 'integer'))]
    #[OA\Response(response: 200, description: 'Success')]
    public function deleteDeckAction($id, Request $request)
    {
        $em = $this->getDoctrine()->getManager();
        if (!$id) {
            return new JsonResponse([
                'success' => false,
                'msg'     => 'The ID of deck is required.'
            ], 400);
        }
        // A deck ID was provided, so we lookup the deck that is being modified.
        /* @var $deck Deck */
        $deck = $this->getDoctrine()->getRepository(\App\Entity\Deck::class)->find($id);
        if (!$deck) {
            return new JsonResponse([
                'success' => false,
                'msg' => 'The deck could not be found'
            ], 404);
        }

		if ($deck->getUser()->getId() !== $this->getUser()->getId()) {
				return new JsonResponse([
						'success' => false,
						'msg'     => 'You are not allowed to delete this deck, you are not the owner.'
				], 401);
		}

		// Unlinks the previous version and the decklists before removing.
		$this->get('decks')->deleteDeck($deck);

		return new JsonResponse([
				'success' => true
		]);
	}

	/**
	 * Publish One Deck
	 *
	 * Try to publish one Deck of the authenticated user
	 * If publication is successful, update the version of the deck and return the id of the decklist
	 * @param Request $request
	 */
	#[OA\Tag(name: 'Deck')]
	#[OA\Parameter(name: 'id', in: 'path', required: true, description: 'The numeric identifier of the Deck to publish', schema: new OA\Schema(type: 'integer'))]
	#[OA\RequestBody(content: new OA\MediaType(mediaType: 'application/x-www-form-urlencoded', schema: new OA\Schema(required: [], properties: [new OA\Property(property: 'description_md', type: 'string', description: 'Description of the Decklist in Markdown'), new OA\Property(property: 'tournament_id', type: 'integer', description: 'Identifier of the Tournament type of the Decklist'), new OA\Property(property: 'precedent_id', type: 'integer', description: 'Identifier of the Predecessor of the Decklist')])))]
	#[OA\Response(response: 200, description: 'Success')]
	public function publishDeckAction($id, Request $request)
	{
		/* @var $deck \App\Entity\Deck */
		$deck = $this->getDoctrine()->getRepository(\App\Entity\Deck::class)->find($id);
		if (!$deck) {
			throw $this->createNotFoundException('Deck not found.');
		}
		if ($this->getUser()->getId() !== $deck->getUser()->getId()) {
			throw $this->createAccessDeniedException("Access denied to this object.");
		}

		$name = \App\Util\LegacyFilter::sanitizeString($request->request->get('name'), false);
		$descriptionMd = trim($request->request->get('description_md'));

		$tournament_id = intval(filter_var($request->request->get('tournament_id'), FILTER_SANITIZE_NUMBER_INT));
		$tournament = $this->getDoctrine()->getManager()->getRepository(\App\Entity\Tournament::class)->find($tournament_id);

		$precedent_id = trim($request->request->get('precedent'));
		if(!preg_match('/^\d+$/', $precedent_id))
		{
			// route decklist_detail hard-coded
			if(preg_match('/view\/(\d+)/', $precedent_id, $matches))
			{
				$precedent_id = $matches[1];
			}
			else
			{
				$precedent_id = null;
			}
		}
		$precedent = $precedent_id ? $this->getDoctrine()->getManager()->getRepository(\App\Entity\Decklist::class)->find($precedent_id) : null;

		try
		{
			$decklist = $this->get('decklist_factory')->createDecklistFromDeck($deck, $name, $descriptionMd);
		}
		catch(\Exception $e)
		{
			return new JsonResponse([
					'success' => FALSE,
					'msg' => $e->getMessage()
			]);
		}

		$decklist->setTournament($tournament);
		$decklist->setPrecedent($precedent);
		$this->getDoctrine()->getManager()->persist($decklist);
		$this->getDoctrine()->getManager()->flush();

		return new JsonResponse([
				'success' => TRUE,
				'msg' => $decklist->getId()
		]);
	}

}
