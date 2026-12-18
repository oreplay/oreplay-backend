<?php

declare(strict_types = 1);

namespace Results\Model\Table;

use App\Lib\Consts\CacheGrp;
use App\Lib\Rbac\Action;
use App\Lib\Rbac\Authorizer;
use App\Model\Table\AppTable;
use App\Model\Table\UsersTable;
use Cake\Cache\Cache;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Exception\ForbiddenException;
use Cake\ORM\Behavior\TimestampBehavior;
use Cake\ORM\Query;
use Cake\ORM\Query\SelectQuery;
use Cake\Validation\Validator;
use DateTime;
use RestApi\Lib\Exception\DetailedException;
use Results\Lib\Rbac\EventDomain;
use Results\Model\Entity\Event;

/**
 * @property FederationsTable $Federations
 * @property OrganizersTable $Organizers
 * @property UsersTable $Users
 * @property StagesTable $Stages
 */
class EventsTable extends AppTable
{
    public const string AUTHORIZATION_OBJECT = 'events';
    public const string AUTHORIZATION_DOMAIN = 'event';

    public function initialize(array $config): void
    {
        $this->addBehavior(TimestampBehavior::class);
        FederationsTable::addHasMany($this);
        OrganizersTable::addHasMany($this);
        StagesTable::addBelongsTo($this)
            ->setSort([StagesTable::field('created') => 'ASC']);
        $this->belongsToMany(UsersTable::name(), [
            'joinTable' => 'users_events',
        ]);
    }

    public static function load(): self
    {
        /** @var EventsTable $table */
        $table = parent::load();
        return $table;
    }

    public function getRecentEvents(): array
    {
        return Cache::remember('_recentEvents', function () {
            return $this->find('list', keyField: 'id', valueField: function (Event $event) {
                return [
                    'description' => $event->description,
                    'initial_date' => $event->initial_date?->format('Y-m-d'),
                ];
            })
                ->where([
                    'initial_date <=' => (new DateTime('+2 days'))->format('Y-m-d'),
                    'final_date >=' => (new DateTime('-7 days'))->format('Y-m-d'),
                    'is_hidden' => false,
                ])
                ->toArray();
        }, CacheGrp::EXTRALONG);
    }

    public function patchFromNewValidatingFederation(array $data): Event
    {
        /** @var Event $event */
        $event = $this->patchFromNewWithUuid($data);
        if ($data['federation_id'] ?? null) {
            $federation = $this->Federations->findById($data['federation_id'])->first();
            if (!$federation) {
                throw new DetailedException('federation_id could not be found, contact support');
            }
            $event->federation_id = $data['federation_id'];
        }
        return $event;
    }

    /**
     * Generate a paginated events query with a given set of filters
     * @param array $filters Array of query filters
     * @return Query With the selected events
     * @throws BadRequestException If a filter value is not within allowed range
     */
    public function findPaginatedEvents(array $filters, Authorizer $authorizer, ?string $userId = null): Query
    {
        $today = new DateTime('now');
        $today = $today->format('Y-m-d');

        $query = $this->find();

        $isShowHiddenOn = ($filters['show_hidden'] ?? null) === '1';
        $this->_applyHiddenVisibility($query, $isShowHiddenOn, $userId, $authorizer);

        $description = $filters['description'] ?? null;
        if ($description) {
            $query->where(['description like' => "%" . $description . "%"]);
        }

        $when = $filters['when'] ?? null;
        //Filter by ?when='today','past',future
        if ($when) {
            // case today
            if ($when === 'today') {
                $filters['initial_date:lte'] = $today;
                $filters['final_date:gte'] = $today;
                // case past
            } elseif ($when === 'past') {
                $filters['final_date:lt'] = $today;
                // case future
            } elseif ($when === 'future') {
                $filters['initial_date:gt'] = $today;
                // sorry man, it was not meant to be
            } else {
                throw new BadRequestException("?when must be either null or a literal 'today', 'future, or 'past'.");
            }
        }

        $query = $query->handleTimeFilter($filters, 'initial_date');
        $query = $query->handleTimeFilter($filters, 'final_date');

        $managerId = $filters['user_id'] ?? null;
        if ($managerId) {
            $managed = $authorizer->reach($managerId, self::AUTHORIZATION_OBJECT, Action::FULL);
            $query->where([$this->aliasField('id') . ' IN' => $managed->assignedIds]);
        }

        if ($when === 'future') {
            $query->orderByAsc('initial_date');
        } else {
            $query->orderByDesc('initial_date');
        }
        // Return query
        return $query->contain(OrganizersTable::name());
    }

    private function _applyHiddenVisibility(
        Query $query,
        bool $showHidden,
        ?string $userId,
        Authorizer $authorizer
    ): void {
        $isVisible = [$this->aliasField('is_hidden') => false];
        if (!$showHidden || !$userId) {
            $query->where($isVisible);
            return;
        }
        $readable = $authorizer->reach($userId, self::AUTHORIZATION_OBJECT, Action::READ);
        if ($readable->coversEveryDomain) {
            return;
        }
        $query->where(['OR' => [$isVisible, $this->aliasField('id') . ' IN' => $readable->assignedIds]]);
    }

    /**
     * The event's own time zone, which is where an IOF XML upload gets its offset from: the standard
     * carries local times with no offset at all (docs/upload-xml-input.md 2B).
     */
    public function getTimezone(string $eventId): ?string
    {
        $row = $this->find()
            ->select(['timezone'])
            ->where(['id' => $eventId])
            ->disableHydration()
            ->first();
        return ($row['timezone'] ?? '') ?: null;
    }

    public function getEventWithRelations(string $id): Event
    {
        $query = $this->find()
            ->contain(FederationsTable::name())
            ->contain(OrganizersTable::name())
            ->contain(StagesTable::name(), function (Query $q) use ($id) {
                return $q->contain(UploadLogsTable::name(), function (SelectQuery $logs) use ($id) {
                    return UploadLogsTable::load()->keepOnlyNewestPerState($logs, $id);
                })->contain(StageTypesTable::name());
            })
            ->where(['Events.id' => $id]);
        /** @var Event $res */
        $res = $query->firstOrFail();
        return $res;
    }

    public function getEventFromUser(string $eventId, string $userId): Event
    {
        /** @var Event $event */
        $event = $this->find()
            ->where(['id' => $eventId])
            ->contain(UsersTable::name(), function (Query $query) use ($userId) {
                return $query->where([
                    'Users.id' => $userId,
                ]);
            })
            ->firstOrFail();
        if (!$event->getFirstUser() && !UsersTable::load()->get($userId)->isManager()) {
            throw new ForbiddenException('Event not from this user');
        }
        return $event;
    }

    public function getAuthorizedEvent(string $eventId, string $userId, string $action, Authorizer $authorizer): Event
    {
        /** @var Event $event */
        $event = $this->get($eventId);
        if (!$authorizer->can($userId, EventDomain::of($eventId), self::AUTHORIZATION_OBJECT, $action)) {
            throw new ForbiddenException('Event not from this user');
        }
        return $event;
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->add('final_date', 'checkDates', [
                'rule' => function ($value, $context) {
                    if (
                        isset($context['data']['initial_date']) &&
                        strtotime($value) < strtotime($context['data']['initial_date'])
                    ) {
                        return false;
                    }
                    return true;
                },
                'message' => 'The final date cannot be earlier than the initial date.'
            ]);

        return $validator;
    }
}
