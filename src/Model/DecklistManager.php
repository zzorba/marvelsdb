<?php

namespace App\Model;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\RouterInterface;
use Psr\Log\LoggerInterface;
use App\Entity\User;
use App\Entity\Pack;
use Doctrine\ORM\Query;
use Doctrine\ORM\Tools\Pagination\Paginator;
use App\Entity\Faction;
use App\Entity\Card;
use Doctrine\Common\Collections\ArrayCollection;

/**
 * The job of this class is to find and return decklists
 * @author alsciende
 * @property integer $maxcount Number of found rows for last request
 *
 */
// a new instance per use, as in the 3.4 config (shared: false)
#[\Symfony\Component\DependencyInjection\Attribute\Autoconfigure(shared: false)]
class DecklistManager
{
	protected $doctrine;
	protected $request_stack;
	protected $router;
	protected $logger;

	protected $faction;
	protected $page = 1;
	protected $start = 0;
	protected $limit = 30;
	protected $maxcount = 0;
	protected $popularityString = '(1+d.nbVotes)/(1 + POWER(DATE_DIFF(CURRENT_TIMESTAMP(), d.dateCreation), 1) )';

	public function __construct(EntityManagerInterface $doctrine, RequestStack $request_stack, RouterInterface $router, LoggerInterface $logger)
	{
		$this->doctrine = $doctrine;
		$this->request_stack = $request_stack;
		$this->router = $router;
		$this->logger = $logger;
	}

	public function setFaction(?Faction $faction = null)
	{
		$this->faction = $faction;
	}

	public function setLimit($limit)
	{
		$this->limit = $limit;
	}

	public function setPage($page)
	{
		$this->page = max($page, 1);
		$this->start = ($this->page - 1) * $this->limit;
	}

	public function getMaxCount()
	{
		return $this->maxcount;
	}

	/**
	 * creates the basic query builder and initializes it
	 */
	private function getQueryBuilder()
	{
		$qb = $this->doctrine->createQueryBuilder();
		$qb->select('d');
		$qb->from(\App\Entity\Decklist::class, 'd');
		//$qb->addSelect('JSON_EXTRACT(d.meta, "aspect") as meta');
		$qb->setFirstResult($this->start);
		$qb->setMaxResults($this->limit);
		$qb->distinct();

		$qb->andWhere('d.nextDeck IS NULL');
		return $qb;
	}

	/**
	 * creates the paginator around the query
	 * @param Query $query
	 */
	private function getPaginator(Query $query, $withCount = true)
	{
		$paginator = new Paginator($query, $fetchJoinCollection = FALSE);

		$paginator->setUseOutputWalkers(false);
		if ($withCount) {
			$this->maxcount = $paginator->count();
		}
		return $paginator;
	}

	public function getEmptyList()
	{
		$this->maxcount = 0;
		return new ArrayCollection([]);
	}

	public function findDecklistsByPopularity($withCount = true)
	{
		$qb = $this->getQueryBuilder();
		$qb->orderBy('d.pop', 'DESC');

		return $this->getPaginator($qb->getQuery(), $withCount);
	}

	public function findDecklistsByTrending($withCount = true)
	{
		$qb = $this->getQueryBuilder();
		$qb->andWhere('d.dateCreation > :twoMonthsAgo');
		$qb->setParameter(':twoMonthsAgo', new \DateTime('-2 months'));
		$qb->orderBy('d.pop', 'DESC');
		return $this->getPaginator($qb->getQuery(), $withCount);
	}

	public function findDecklistsByAge($ignoreEmptyDescriptions = FALSE, $withCount = true)
	{
		$qb = $this->getQueryBuilder();
		if ($ignoreEmptyDescriptions){
			$qb->andWhere('LENGTH(d.descriptionHtml) > 199');
		}
		$qb->orderBy('d.dateCreation', 'DESC');
		return $this->getPaginator($qb->getQuery(), $withCount);
	}

	public function findDecklistsByFavorite(User $user)
	{
		$qb = $this->getQueryBuilder();
		$qb->leftJoin('d.favorites', 'u');
		$qb->andWhere('u = :user');
		$qb->setParameter('user', $user);
		$qb->orderBy('d.dateCreation', 'DESC');
		return $this->getPaginator($qb->getQuery());
	}

	public function findDecklistsByAuthor(User $user)
	{
		$qb = $this->getQueryBuilder();
		$qb->andWhere('d.user = :user');
		$qb->setParameter('user', $user);
		$qb->orderBy('d.dateCreation', 'DESC');
		return $this->getPaginator($qb->getQuery());
	}

	public function findDecklistsByCard(Card $card, $ignoreEmptyDescriptions = FALSE)
	{
		$qb = $this->getQueryBuilder();
		$qb->innerJoin('d.slots', "s");
		$qb->andWhere("s.card = :card");
		$qb->setParameter("card", $card);
		if ($ignoreEmptyDescriptions){
			$qb->andWhere('LENGTH(d.descriptionHtml) > 199');
		}
		$qb->addOrderBy('d.pop', 'DESC');
		$qb->addOrderBy('d.dateCreation', 'DESC');
		return $this->getPaginator($qb->getQuery());
	}

	public function findDecklistsByHero(Card $character, $ignoreEmptyDescriptions = FALSE, $withCount = true)
	{
		$qb = $this->getQueryBuilder();
		$qb->andWhere('d.character = :character');
		$qb->setParameter('character', $character);
		if ($ignoreEmptyDescriptions){
			$qb->andWhere('LENGTH(d.descriptionHtml) > 199');
		}
		$qb->orderBy('d.pop', 'DESC');
		return $this->getPaginator($qb->getQuery(), $withCount);
	}

	public function findDecklistsInHallOfFame()
	{
		$qb = $this->getQueryBuilder();
		$qb->andWhere('d.nbVotes > 10');
		$qb->orderBy('d.nbVotes', 'DESC');
		return $this->getPaginator($qb->getQuery());
	}

	public function findDecklistsInHotTopic()
	{
		$qb = $this->getQueryBuilder();
		$qb->addSelect('(SELECT count(co) FROM App\Entity\Comment co WHERE co.decklist=d AND DATE_DIFF(CURRENT_TIMESTAMP(), co.dateCreation)<1) AS HIDDEN nbRecentComments');
		$qb->orderBy('nbRecentComments', 'DESC');
		$qb->orderBy('d.nbComments', 'DESC');
		return $this->getPaginator($qb->getQuery());
	}

	public function findDecklistsInTournaments()
	{
		$qb = $this->getQueryBuilder();
		$qb->andWhere('d.tournament is not null');
		$qb->orderBy('d.dateCreation', 'DESC');
		return $this->getPaginator($qb->getQuery());
	}

	public function findDecklistsInSolo()
	{
		$qb = $this->getQueryBuilder();
		$qb->andWhere("d.tags like '%solo%'");
		$qb->orderBy('d.dateCreation', 'DESC');
		return $this->getPaginator($qb->getQuery());
	}

	public function findDecklistsInMultiplayer()
	{
		$qb = $this->getQueryBuilder();
		$qb->andWhere("d.tags like '%multiplayer%'");
		$qb->orderBy('d.dateCreation', 'DESC');
		return $this->getPaginator($qb->getQuery());
	}

	public function findDecklistsInBeginner()
	{
		$qb = $this->getQueryBuilder();
		$qb->andWhere("d.tags like '%beginner%'");
		$qb->orderBy('d.dateCreation', 'DESC');
		return $this->getPaginator($qb->getQuery());
	}

	public function findDecklistsInTheme()
	{
		$qb = $this->getQueryBuilder();
		$qb->andWhere("d.tags like '%theme%'");
		$qb->orderBy('d.dateCreation', 'DESC');
		return $this->getPaginator($qb->getQuery());
	}

	public function findDecklistsWithComplexSearch($user = false)
	{
		$request = $this->request_stack->getCurrentRequest();

		$cards_code = ($request->query->all()['cards'] ?? null);
		if(!is_array($cards_code)) {
			$cards_code = [];
		}

		$faction_code = \App\Util\LegacyFilter::sanitizeString($request->query->get('faction'));
		if($faction_code) {
			$faction = $this->doctrine->getRepository(\App\Entity\Faction::class)->findOneBy(['code' => $faction_code]);
			$faction = $faction->getCode();
		}

		$aspect = false;
		$aspect_code = \App\Util\LegacyFilter::sanitizeString($request->query->get('aspect'));
		if($aspect_code) {
			$aspect = $this->doctrine->getRepository(\App\Entity\Faction::class)->findOneBy(['code' => $aspect_code]);
		}

		$hero = false;
		$hero_code = \App\Util\LegacyFilter::sanitizeString($request->query->get('hero'));
		if($hero_code) {
			$hero = $this->doctrine->getRepository(\App\Entity\Card::class)->findOneBy(['code' => $hero_code]);
		}

		$author_name = \App\Util\LegacyFilter::sanitizeString($request->query->get('author'));

		$decklist_name = \App\Util\LegacyFilter::sanitizeString($request->query->get('name'));

		$sort = $request->query->get('sort');

		$packs = ($request->query->all()['packs'] ?? null);

		$collection = \App\Util\LegacyFilter::sanitizeString($request->query->get('collection'));
		if (!$packs && $collection && $user) {
			// figure out users collection and assign the packs here!
			$owned_packs = $user->getOwnedPacks();
			if ($owned_packs) {
				$packs = explode(',', $owned_packs);
			}
		}

		$qb = $this->getQueryBuilder();
		$joinTables = [];

		if($hero) {
			$qb->innerJoin('d.character', "hero");
			$qb->andWhere("hero.code = :hero");
			$qb->setParameter("hero", $hero->getCode());
		}

		$tag = \App\Util\LegacyFilter::sanitizeString($request->query->get('tag'));
		if($tag) {
			switch($tag) {
				case "multiplayer":
					$qb->andWhere("d.tags like '%multiplayer%'");
					break;
				case "theme":
					$qb->andWhere("d.tags like '%theme%'");
					break;
				case "beginner":
					$qb->andWhere("d.tags like '%beginner%'");
					break;
				case "solo":
					$qb->andWhere("d.tags like '%solo%'");
					break;
			}
		}

		$category = \App\Util\LegacyFilter::sanitizeString($request->query->get('category'));
		if($category) {
			switch($category) {
				case "favorites":
					$qb->leftJoin('d.favorites', 'u');
					$qb->andWhere('u = :user');
					$qb->setParameter('user', $user);
					$qb->orderBy('d.dateCreation', 'DESC');
					break;
				case "mine":
					if ($user) {
						$qb->andWhere('d.user = :user');
						$qb->setParameter('user', $user);
						$qb->orderBy('d.dateCreation', 'DESC');
					} else {
						$qb->andWhere('true = false');
					}
					break;
			}
		}

		if(!empty($faction)) {
			$qb->andWhere('d.meta like :aspect');
			$qb->setParameter('aspect', "%$faction%");
		}

		if(!empty($aspect)) {
			$qb->andWhere('d.meta like :aspect');
			$qb->setParameter('aspect', "%".$aspect->getCode()."%");
		}

		if(!empty($author_name)) {
			$qb->innerJoin('d.user', 'u');
			$joinTables[] = 'd.user';
			$qb->andWhere('u.username = :username');
			$qb->setParameter('username', $author_name);
		}
		if(! empty($decklist_name)) {
			$qb->andWhere('d.name like :deckname');
			$qb->setParameter('deckname', "%$decklist_name%");
		}
		if(!empty($cards_code) || !empty($packs)) {
			if (!empty($cards_code) ) {
				foreach ($cards_code as $i => $card_code) {
					/* @var $card \App\Entity\Card */
					$card = $this->doctrine->getRepository(\App\Entity\Card::class)->findOneBy(array('code' => $card_code));
					if ($card->getType()->getCode() == "hero"){
						$qb->innerJoin('d.character', "s$i");
						$qb->andWhere("s$i.code = :card$i");
						$qb->setParameter("card$i", $card_code);
						$packs[] = $card->getPack()->getId();
					} else if ($card->getType()->getCode() == "alter_ego" && !empty($card->getLinkedFrom())) {
						$qb->innerJoin('d.character', "s$i");
						$qb->andWhere("s$i.code = :card$i");
						$qb->setParameter("card$i", $card->getLinkedFrom()[0]->getCode());
						$packs[] = $card->getPack()->getId();
					} else {
						$packs[] = $card->getPack()->getId();
						$cardsOr = [$card];
						$dupeToCheck = $card;
						// if the card is a duplicate of another
						if ($card->getDuplicateOf()) {
							$cardsOr[] = $card->getDuplicateOf();
							$dupeToCheck = $card->getDuplicateOf();
						}
						// look up what this card duplicates and search for those also
						if ($dupeToCheck->getDuplicates()) {
							foreach($dupeToCheck->getDuplicates() as $j => $dupe) {
								$cardsOr[] = $dupe;
							}
						}
						$qb->innerJoin('d.slots', "s$i");
						$qb->andWhere("s$i.card IN (:card$i)");
						$qb->setParameter("card$i", $cardsOr);
					}
				}
			}
			if (!empty($packs)) {
				// find all cards and all duplicates connected to them to filter the decklists
				$query = $this->doctrine->createQueryBuilder();
				$query->select("c.code");
				$query->from(\App\Entity\Card::class,"c");
				$query->andWhere($query->expr()->in('c.pack', $packs));
				$result = $query->getQuery()->getResult(Query::HYDRATE_ARRAY);

				$codes = [];
				foreach($result as $card) {
					$codes[] = $card['code'];
				}

				$query = $this->doctrine->createQueryBuilder();
				$query->select("c2.code");
				$query->from(\App\Entity\Card::class,"c");
				$query->innerJoin(\App\Entity\Card::class, 'c2', 'WITH', 'c2.duplicate_of = c');
				$query->andWhere($query->expr()->in('c.pack', $packs));
				$result = $query->getQuery()->getResult(Query::HYDRATE_ARRAY);

				foreach($result as $card) {
					$codes[] = $card['code'];
				}

				$query = $this->doctrine->createQueryBuilder();
				$query->select("c.code");
				$query->from(\App\Entity\Card::class,"c");
				$query->innerJoin(\App\Entity\Card::class, 'c2', 'WITH', 'c2.duplicate_of = c');
				$query->andWhere($query->expr()->in('c2.pack', $packs));
				$result = $query->getQuery()->getResult(Query::HYDRATE_ARRAY);

				foreach($result as $card) {
					$codes[] = $card['code'];
				}

				$sub = $this->doctrine->createQueryBuilder();
				$sub->select("c");
				$sub->from(\App\Entity\Card::class,"c");
				$sub->innerJoin(\App\Entity\Decklistslot::class, 's', 'WITH', 's.card = c');
				$sub->where('s.decklist = d');
				$sub->andWhere($sub->expr()->notIn('c.code', $codes));
				$qb->andWhere($qb->expr()->not($qb->expr()->exists($sub->getDQL())));
			}
		}

		switch($sort) {
			case 'date':
				$qb->orderBy('d.dateCreation', 'DESC');
				break;
			case 'likes':
				$qb->orderBy('d.nbVotes', 'DESC');
				break;
			case 'activity':
				$qb->addSelect('(SELECT count(co) FROM App\Entity\Comment co
					WHERE co.decklist=d AND DATE_DIFF(CURRENT_TIMESTAMP(), co.dateCreation)<1) AS HIDDEN nbRecentComments
				');
				$qb->orderBy('nbRecentComments', 'DESC');
				$qb->orderBy('d.nbComments', 'DESC');
				break;
			case 'reputation':
				if(!in_array('d.user', $joinTables)) {
					$qb->innerJoin('d.user', 'u');
				}
				$qb->addSelect('u.reputation AS HIDDEN reputation');
				$qb->orderBy('reputation', 'DESC');
				break;
			case 'popularity':
			default:
				$qb->orderBy('d.pop', 'DESC');
				break;
		}

		return $this->getPaginator($qb->getQuery());
	}

	public function getNumberOfPages()
	{
		return intval(ceil($this->maxcount / $this->limit));
	}

	public function getAllPages()
	{
		$request = $this->request_stack->getCurrentRequest();
		$route = $request->get('_route');
		$route_params = $request->get('_route_params');
		$query = $request->query->all();

		$params = $query + $route_params;

		$number_of_pages = $this->getNumberOfPages();
		$pages = [];
		for ($page = 1; $page <= $number_of_pages; $page ++) {
			$pages[] = array(
				"numero" => $page,
				"url" => $this->router->generate($route, ["page" => $page] + $params),
				"current" => $page == $this->page
			);
		}
		return $pages;
	}

	public function getClosePages()
	{
		$allPages = $this->getAllPages();
		$numero_courant = $this->page - 1;
		$pages = [];
		foreach($allPages as $numero => $page) {
			if($numero === 0
					|| $numero === count($allPages) - 1
					|| abs($numero - $numero_courant) <= 2)
			{
				$pages[] = $page;
			}
		}
		return $pages;
	}

	public function getPreviousUrl()
	{
		if($this->page === 1) return null;

		$request = $this->request_stack->getCurrentRequest();
		$route = $request->get('_route');
		$routeParams = $request->get('_route_params');
		$params = $request->query->all();
		$previous_page = max(1, $this->page - 1);

		return $this->router->generate($route, [ "page" => $previous_page ] + $routeParams + $params);
	}

	public function getNextUrl()
	{
		if($this->page === $this->getNumberOfPages()) return null;

		$request = $this->request_stack->getCurrentRequest();
		$route = $request->get('_route');
		$routeParams = $request->get('_route_params');
		$params = $request->query->all();
		$next_page = min($this->getNumberOfPages(), $this->page + 1);

		return $this->router->generate($route, [ "page" => $next_page ] + $routeParams + $params);
	}

}
