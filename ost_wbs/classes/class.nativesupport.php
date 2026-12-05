<?php

class NativeSupport
{
    private const WRITES = [
        'ticket' => ['add', 'reply', 'close', 'setstatus', 'assign', 'transfer', 'addnote', 'updatefields', 'addcollaborator', 'link', 'unlink'],
        'tasks' => ['add', 'setstatus'],
    ];

    private const READS = [
        'ticket' => ['search', 'thread', 'collaborators', 'attachments', 'detail', 'events', 'changes', 'downloadattachment', 'related'],
        'status' => ['all'],
        'cannedresponse' => ['all'],
        'organization' => ['all', 'specific', 'users'],
        'topics' => ['fields'],
        'staff' => ['all'],
        'team' => ['all'],
    ];

    private $agent;

    public static function handles($resource, $operation)
    {
        return in_array($operation, array_merge(
            self::READS[$resource] ?? [], self::WRITES[$resource] ?? []
        ), true);
    }

    public function __construct($keyId)
    {
        global $ost, $cfg, $thisstaff;

        if (!defined('OSTICKET_NATIVE') || !OSTICKET_NATIVE) {
            throw new RuntimeException('Native osTicket integration is not configured.');
        }

        $bindings = defined('OSTICKET_AGENT_KEYS') ? OSTICKET_AGENT_KEYS : [];
        if (!isset($bindings[$keyId])) {
            throw new RuntimeException('This API key is not bound to an osTicket agent.');
        }

        Bootstrap::defineTables(TABLE_PREFIX);
        Bootstrap::i18n_prep();
        Bootstrap::loadCode();
        Bootstrap::connect();
        $ost = osTicket::start();
        $cfg = $ost->getConfig();

        $this->agent = Staff::lookup($bindings[$keyId]);
        if (!$this->agent || !$this->agent->isActive()) {
            throw new RuntimeException('The assigned osTicket agent is inactive or missing.');
        }
        $thisstaff = $this->agent;
    }

    public function run($resource, $operation, array $parameters)
    {
        $write = in_array($operation, self::WRITES[$resource] ?? [], true);
        Helper::validRequest($write ? ['POST', 'PUT'] : ['GET']);
        if ($write) {
            Helper::checkPermission();
        }

        return match ("$resource.$operation") {
            'ticket.add' => $this->createTicket($parameters),
            'ticket.search' => $this->search($parameters),
            'ticket.detail' => $this->detail($parameters),
            'ticket.events' => $this->events($parameters),
            'ticket.changes' => $this->changes($parameters),
            'ticket.downloadattachment' => $this->downloadAttachment($parameters),
            'ticket.related' => $this->related($parameters),
            'ticket.link' => $this->changeRelationship($parameters, true),
            'ticket.unlink' => $this->changeRelationship($parameters, false),
            'cannedresponse.all' => $this->cannedResponses($parameters),
            'ticket.thread' => $this->thread($parameters),
            'ticket.collaborators' => $this->collaborators($parameters),
            'ticket.addcollaborator' => $this->addCollaborator($parameters),
            'ticket.attachments' => $this->attachments($parameters),
            'status.all' => $this->statuses($parameters),
            'organization.all' => $this->organizations($parameters),
            'organization.specific' => $this->organizationDetails($parameters),
            'organization.users' => $this->organizationUsers($parameters),
            'ticket.reply', 'ticket.close' => $this->reply($parameters, $operation === 'close'),
            'ticket.setstatus' => $this->ticketStatus($parameters),
            'ticket.assign' => $this->assign($parameters),
            'ticket.transfer' => $this->transfer($parameters),
            'ticket.addnote' => $this->addNote($parameters),
            'ticket.updatefields' => $this->updateField($parameters),
            'topics.fields' => $this->topicFields($parameters),
            'staff.all' => $this->directory(Staff::objects()->filter(['isactive' => 1])->order_by('staff_id'), $parameters),
            'team.all' => $this->directory(Team::objects()->filter(['flags__hasbit' => Team::FLAG_ENABLED])->order_by('team_id'), $parameters),
            'tasks.add' => $this->createTask($parameters),
            'tasks.setstatus' => $this->taskStatus($parameters),
        };
    }

    private function id(array $parameters, $field)
    {
        $id = Helper::unsignedInteger($parameters[$field] ?? null);
        if (strlen(ltrim($id, '0')) > 10 || (int) $id < 1 || (int) $id > 4294967295) {
            throw new InvalidArgumentException("$field must be a positive ID.");
        }
        return (int) $id;
    }

    private function text(array $parameters, $field, $required = false)
    {
        $value = $parameters[$field] ?? '';
        if (!is_string($value) || ($required && trim($value) === '')) {
            throw new InvalidArgumentException("Invalid $field.");
        }
        return $value;
    }

    private function page($query, array $parameters)
    {
        $page = $this->id($parameters + ['page' => 1], 'page');
        $limit = $this->id($parameters + ['limit' => 25], 'limit');
        if ($limit > 100 || $page > 10000) {
            throw new InvalidArgumentException('Page or page size exceeds the supported range.');
        }

        return [$query->limit($limit + 1)->offset(($page - 1) * $limit), $page, $limit];
    }

    private function result(array $items, $page, $limit)
    {
        return [
            'items' => array_slice($items, 0, $limit),
            'page' => $page,
            'limit' => $limit,
            'has_more' => count($items) > $limit,
        ];
    }

    private function ticket(array $parameters, $permission = null)
    {
        $ticket = Ticket::lookup($this->id($parameters, 'ticket_id'));
        if (!$ticket || !$ticket->checkStaffPerm($this->agent, $permission)) {
            throw new RuntimeException('Ticket unavailable for this agent or operation.');
        }
        return $ticket;
    }

    private function search(array $parameters)
    {
        $tickets = $this->visibleTickets();
        foreach (['status_id', 'dept_id', 'staff_id', 'team_id', 'user_id'] as $field) {
            if (isset($parameters[$field])) {
                $tickets->filter([$field => $this->id($parameters, $field)]);
            }
        }
        foreach (['updated_from' => 'gte', 'updated_to' => 'lt'] as $field => $comparison) {
            if (isset($parameters[$field])) {
                $value = $this->text($parameters, $field);
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                if (!$date || $date->format('Y-m-d') !== $value) {
                    throw new InvalidArgumentException("$field must use YYYY-MM-DD.");
                }
                $tickets->filter(["lastupdate__$comparison" => $date->format('Y-m-d H:i:s')]);
            }
        }
        foreach (['overdue' => 'isoverdue', 'unanswered' => 'isanswered'] as $filter => $column) {
            $value = $this->optionalBoolean($parameters, $filter);
            if ($value !== null) {
                $tickets->filter([$column => (int) ($filter === 'unanswered' ? !$value : $value)]);
            }
        }
        $unassigned = $this->optionalBoolean($parameters, 'unassigned');
        if ($unassigned !== null) {
            $unassignedFilter = ['staff_id' => 0, 'team_id' => 0];
            $tickets->filter($unassigned ? $unassignedFilter : Q::not($unassignedFilter));
        }
        if (isset($parameters['q'])) {
            $term = trim($this->text($parameters, 'q', true));
            $tickets->filter(Q::any(['number__contains' => $term, 'cdata__subject__contains' => $term]));
        }

        [$rows, $page, $limit] = $this->page($tickets->order_by('-lastupdate', '-ticket_id'), $parameters);
        $items = [];
        foreach ($rows as $ticket) {
            if ($ticket->checkStaffPerm($this->agent)) {
                $items[] = $this->ticketSummary($ticket);
            }
        }
        return $this->result($items, $page, $limit);
    }

    private function optionalBoolean(array $parameters, $name)
    {
        if (!array_key_exists($name, $parameters)) {
            return null;
        }
        $value = filter_var($parameters[$name], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($value === null) {
            throw new InvalidArgumentException("$name must be a boolean.");
        }
        return $value;
    }

    private function visibleTickets()
    {
        $visibility = new Q([], Q::ANY);
        foreach (Ticket::staffAttachmentTicketSets($this->agent) as $set) {
            $visibility->add(new Q(['ticket_id__in' => $set]));
        }
        return Ticket::objects()->filter($visibility);
    }

    private function ticketSummary($ticket)
    {
        return [
            'id' => $ticket->getId(),
            'number' => $ticket->getNumber(),
            'subject' => $ticket->getSubject() ?: ($ticket->cdata->subject ?? ""),
            'status_id' => $ticket->getStatusId(),
            'dept_id' => $ticket->getDeptId(),
            'staff_id' => $ticket->getStaffId(),
            'team_id' => $ticket->getTeamId(),
            'user_id' => $ticket->getUserId(),
            'last_update' => $ticket->lastupdate,
            'updated' => $ticket->updated,
            'overdue' => $ticket->isOverdue(),
            'answered' => $ticket->isAnswered(),
        ];
    }

    private function detail(array $parameters)
    {
        if (isset($parameters['ticket_number']) && !isset($parameters['ticket_id'])) {
            $ticket = Ticket::lookupByNumber($this->text($parameters, 'ticket_number', true));
            if (!$ticket || !$ticket->checkStaffPerm($this->agent)) {
                throw new RuntimeException('Ticket unavailable for this agent or operation.');
            }
        } else {
            $ticket = $this->ticket($parameters);
        }

        $forms = [];
        foreach (DynamicFormEntry::forTicket($ticket->getId()) as $form) {
            $fields = [];
            foreach ($form->getAnswers() as $answer) {
                $field = $answer->getField();
                if ($field && !$answer->isDeleted() && $field->isVisibleToStaff()) {
                    $fields[] = [
                        'id' => $field->getId(),
                        'name' => $field->get('name'),
                        'label' => $field->getLabel(),
                        'value' => (string) $answer->toString(),
                        'value_id' => $answer->getIdValue(),
                    ];
                }
            }
            $forms[] = ['title' => $form->getTitle(), 'fields' => $fields];
        }

        return $this->ticketSummary($ticket) + [
            'priority_id' => $ticket->getPriorityId() ?: ($ticket->cdata->priority ?? null),
            'sla_id' => $ticket->getSLAId(),
            'topic_id' => $ticket->getTopicId(),
            'due_date' => $ticket->getDueDate(),
            'estimated_due_date' => $ticket->getEstDueDate(),
            'forms' => $forms,
        ];
    }

    private function events(array $parameters)
    {
        $ticket = $this->ticket($parameters);
        $events = $ticket->getThread()->getEvents()->order_by('timestamp', 'id');
        [$rows, $page, $limit] = $this->page($events, $parameters);
        $items = [];
        foreach ($rows as $event) {
            $items[] = [
                'id' => $event->id,
                'event' => ThreadEventType::getNameById($event->event_id),
                'actor' => (string) $event->getUserName(),
                'timestamp' => $event->timestamp,
            ];
        }
        return $this->result($items, $page, $limit);
    }

    private function changes(array $parameters)
    {
        $limit = $this->id($parameters + ['limit' => 25], 'limit');
        if ($limit > 100) {
            throw new InvalidArgumentException('Page size exceeds the supported range.');
        }

        $cursor = $this->text($parameters, 'cursor');
        $tickets = $this->visibleTickets()->filter(['updated__lt' => SqlFunction::NOW()]);
        if ($cursor !== '') {
            $parts = explode('|', $cursor);
            $date = count($parts) === 2 ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $parts[0]) : false;
            if (!$date || $date->format('Y-m-d H:i:s') !== $parts[0]) {
                throw new InvalidArgumentException('Invalid change cursor.');
            }
            $id = $this->id(['ticket_id' => $parts[1]], 'ticket_id');
            $tickets->filter(Q::any([
                'updated__gt' => $parts[0],
                new Q(['updated' => $parts[0], 'ticket_id__gt' => $id]),
            ]));
        }

        $items = [];
        $hasMore = false;
        foreach ($tickets->order_by('updated', 'ticket_id')->limit($limit + 1) as $ticket) {
            if (count($items) === $limit) {
                $hasMore = true;
                break;
            }
            $cursor = $ticket->updated . '|' . $ticket->getId();
            if ($ticket->checkStaffPerm($this->agent)) {
                $items[] = $this->ticketSummary($ticket);
            }
        }
        return ['items' => $items, 'next_cursor' => $cursor, 'has_more' => $hasMore];
    }

    private function downloadAttachment(array $parameters)
    {
        $ticket = $this->ticket($parameters);
        $attachment = $this->visibleAttachments($ticket, $parameters)
            ->filter(['id' => $this->id($parameters, 'attachment_id')])->first();
        if (!$attachment || !($file = $attachment->getFile())) {
            throw new RuntimeException('Attachment unavailable on this ticket.');
        }

        $size = (int) $file->getSize();
        if ($size > 8 * 1024 * 1024) {
            throw new RuntimeException('The attachment exceeds the 8 MiB download limit.');
        }
        $storage = $file->open();
        $data = '';
        while (strlen($data) < $size && ($chunk = $storage->read()) !== false && $chunk !== '') {
            $data .= $chunk;
        }
        if (strlen($data) !== $size) {
            throw new RuntimeException('Attachment storage could not supply the expected file size.');
        }

        return [
            'attachment_id' => $attachment->getId(),
            'filename' => $attachment->getFilename(),
            'mime_type' => $file->getMimeType(),
            'size_bytes' => $size,
            'content_base64' => base64_encode($data),
        ];
    }

    private function related(array $parameters)
    {
        $ticket = $this->ticket($parameters);
        if (!$ticket->isParent() && !$ticket->isChild()) {
            return ['ticket_id' => $ticket->getId(), 'items' => [], 'page' => 1, 'limit' => 25, 'has_more' => false];
        }

        $parentId = $ticket->getPid() ?: $ticket->getId();
        $relations = $this->visibleTickets()->filter(Q::any([
            'ticket_id' => $parentId,
            'ticket_pid' => $parentId,
        ]))->exclude(['ticket_id' => $ticket->getId()])->order_by('sort', 'ticket_id');
        [$rows, $page, $limit] = $this->page($relations, $parameters);
        $items = [];
        foreach ($rows as $related) {
            if ($related->checkStaffPerm($this->agent)) {
                $items[] = $this->ticketSummary($related);
            }
        }
        return ['ticket_id' => $ticket->getId(), 'relation' => $ticket->getMergeType() === 'visual' ? 'linked' : 'merged']
            + $this->result($items, $page, $limit);
    }

    private function changeRelationship(array $parameters, $link)
    {
        $parentId = $this->id($parameters, 'ticket_id');
        $childId = $this->id($parameters, 'related_ticket_id');
        if ($parentId === $childId) {
            throw new InvalidArgumentException('Choose two different tickets.');
        }

        $this->assertSuccess(db_query('START TRANSACTION'), [], 'Begin relationship transaction');
        try {
            // Lock in ID order so two requests involving the same tickets serialize.
            Ticket::objects()->filter(['ticket_id__in' => [$parentId, $childId]])
                ->order_by('ticket_id')->lock()->all();
            $result = $link ? $this->link($parameters) : $this->unlink($parameters);
            $this->assertSuccess(db_query('COMMIT'), [], 'Commit relationship transaction');
            return $result;
        } catch (Throwable $e) {
            db_query('ROLLBACK');
            throw $e;
        }
    }

    private function link(array $parameters)
    {
        $parent = $this->ticket($parameters, Ticket::PERM_LINK);
        $child = $this->ticket(['ticket_id' => $parameters['related_ticket_id'] ?? null], Ticket::PERM_LINK);
        if ($parent->getId() === $child->getId() || $parent->isChild() || $child->isParent()
            || ($child->isChild() && $child->getPid() != $parent->getId())
            || $parent->getMergeType() !== 'visual' || $child->getMergeType() !== 'visual') {
            throw new InvalidArgumentException('Select a parent and a compatible ticket to link.');
        }
        if (!$child->isChild()) {
            $linked = Ticket::merge([
                'title' => 'link', 'combine' => 2,
                'tids' => [$parent->getNumber(), $child->getNumber()],
            ]);
            $this->assertSuccess($linked, [], 'Link tickets');
        }
        return ['ticket_id' => $parent->getId(), 'related_ticket_id' => $child->getId(), 'linked' => true];
    }

    private function unlink(array $parameters)
    {
        $parent = $this->ticket($parameters, Ticket::PERM_LINK);
        $child = $this->ticket(['ticket_id' => $parameters['related_ticket_id'] ?? null], Ticket::PERM_LINK);
        if ($child->getPid() != $parent->getId() || !$child->checkStaffUnlinkPerm($this->agent)) {
            throw new InvalidArgumentException('The selected ticket is not a visual child of this parent.');
        }

        $this->assertSuccess(Ticket::unlinkAuthorized([$child->getId()], $this->agent), [], 'Unlink tickets');
        if (!Ticket::objects()->filter(['ticket_pid' => $parent->getId()])->exists()) {
            $parent->setFlag(Ticket::FLAG_LINKED, false);
            $parent->setFlag(Ticket::FLAG_PARENT, false);
            $this->assertSuccess($parent->save(), [], 'Clear empty ticket link group');
        }
        return ['ticket_id' => $parent->getId(), 'related_ticket_id' => $child->getId(), 'linked' => false];
    }

    private function cannedResponses(array $parameters)
    {
        $deptId = isset($parameters['dept_id']) ? $this->id($parameters, 'dept_id') : 0;
        $available = Canned::getCannedResponses($deptId);
        $rows = Canned::objects()->filter(['canned_id__in' => array_keys($available)])
            ->order_by('title', 'canned_id');
        [$rows, $page, $limit] = $this->page($rows, $parameters);
        $items = [];
        foreach ($rows as $response) {
            $items[] = [
                'id' => $response->getId(),
                'dept_id' => $response->getDeptId(),
                'title' => $response->getTitle(),
                'response' => $response->getResponse(),
            ];
        }
        return $this->result($items, $page, $limit);
    }

    private function thread(array $parameters)
    {
        $ticket = $this->ticket($parameters);
        $entries = $ticket->getThreadEntries()
            ->filter(['type__in' => $this->visibleEntryTypes($parameters)])->order_by('created', 'id');
        [$rows, $page, $limit] = $this->page($entries, $parameters);
        $items = [];
        foreach ($rows as $entry) {
            $items[] = [
                'id' => $entry->getId(),
                'type' => $entry->getType(),
                'author' => (string) $entry->getPoster(),
                'title' => $entry->getTitle(),
                'body' => (string) $entry->getBody(),
                'created' => $entry->getCreateDate(),
            ];
        }
        return $this->result($items, $page, $limit);
    }

    private function visibleEntryTypes(array $parameters)
    {
        if (filter_var($parameters['include_notes'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            Helper::checkPermission();
            return ['M', 'R', 'N'];
        }
        return ['M', 'R'];
    }

    private function visibleAttachments($ticket, array $parameters)
    {
        return Attachment::objects()
            ->filter([
                'type' => 'H',
                'thread_entry__thread_id' => $ticket->getThreadId(),
                'thread_entry__type__in' => $this->visibleEntryTypes($parameters),
            ])
            ->exclude(['thread_entry__flags__hasbit' => ThreadEntry::FLAG_HIDDEN])
            ->order_by('id');
    }

    private function attachments(array $parameters)
    {
        $ticket = $this->ticket($parameters);
        $attachments = $this->visibleAttachments($ticket, $parameters);
        [$rows, $page, $limit] = $this->page($attachments, $parameters);
        $items = [];
        foreach ($rows as $attachment) {
            $file = $attachment->getFile();
            $items[] = [
                'id' => $attachment->getId(),
                'entry_id' => $attachment->object_id,
                'filename' => $attachment->getFilename(),
                'mime_type' => $file->getMimeType(),
                'size_bytes' => (int) $file->getSize(),
                'inline' => (bool) $attachment->inline,
            ];
        }
        return $this->result($items, $page, $limit);
    }

    private function collaboratorDetails($collaborator)
    {
        return [
            'id' => $collaborator->getId(),
            'user_id' => $collaborator->getUser()->getId(),
            'name' => (string) $collaborator->getName(),
            'active' => $collaborator->isActive(),
        ];
    }

    private function collaborators(array $parameters)
    {
        $ticket = $this->ticket($parameters);
        [$rows, $page, $limit] = $this->page(
            $ticket->getCollaborators()->order_by('id'), $parameters
        );
        $items = [];
        foreach ($rows as $collaborator) {
            $items[] = $this->collaboratorDetails($collaborator);
        }
        return $this->result($items, $page, $limit);
    }

    private function addCollaborator(array $parameters)
    {
        $ticket = $this->ticket($parameters, Ticket::PERM_EDIT);
        $user = User::lookup($this->id($parameters, 'user_id'));
        if (!$user) {
            throw new InvalidArgumentException('User unavailable.');
        }

        $existing = Collaborator::getIdByUserId($user->getId(), $ticket->getThreadId());
        if ($existing) {
            return $this->collaboratorDetails(Collaborator::lookup($existing));
        }

        $errors = [];
        $collaborator = $ticket->addCollaborator($user, [], $errors);
        $this->assertSuccess($collaborator, $errors, 'Add collaborator');
        return $this->collaboratorDetails($collaborator);
    }

    private function statuses(array $parameters)
    {
        global $cfg;
        $query = TicketStatus::objects()->filter(['mode__hasbit' => TicketStatus::ENABLED]);
        if (isset($parameters['state'])) {
            $state = $this->text($parameters, 'state', true);
            if (!in_array($state, ['open', 'closed', 'archived', 'deleted'], true)) {
                throw new InvalidArgumentException('Unknown ticket state.');
            }
            $query->filter(['state' => $state]);
        }
        [$rows, $page, $limit] = $this->page($query->order_by('id'), $parameters);
        $items = [];
        foreach ($rows as $status) {
            $items[] = [
                'id' => $status->getId(),
                'name' => $status->getName(),
                'state' => $status->getState(),
                'default' => (int) $status->getId() === (int) $cfg->getDefaultTicketStatusId(),
                'reopenable' => $status->isReopenable(),
            ];
        }
        return $this->result($items, $page, $limit);
    }

    private function checkUserDirectory()
    {
        if (!$this->agent->hasPerm(User::PERM_DIRECTORY)) {
            throw new RuntimeException('This agent cannot access the user directory.');
        }
    }

    private function organizations(array $parameters)
    {
        $this->checkUserDirectory();
        $query = Organization::objects();
        if (isset($parameters['q'])) {
            $query->filter(['name__contains' => trim($this->text($parameters, 'q', true))]);
        }
        return $this->directory($query->order_by('name', 'id'), $parameters);
    }

    private function organization(array $parameters)
    {
        $this->checkUserDirectory();
        $organization = Organization::lookup($this->id($parameters, 'org_id'));
        if (!$organization) {
            throw new RuntimeException('Organization unavailable.');
        }
        return $organization;
    }

    private function organizationDetails(array $parameters)
    {
        $organization = $this->organization($parameters);
        return [
            'id' => $organization->getId(),
            'name' => $organization->getName(),
            'user_count' => $organization->getNumUsers(),
        ];
    }

    private function organizationUsers(array $parameters)
    {
        $organization = $this->organization($parameters);
        return $this->directory(
            User::objects()->filter(['org_id' => $organization->getId()])->order_by('name', 'id'),
            $parameters
        );
    }

    private function status(array $parameters, $closing = false)
    {
        $status = TicketStatus::lookup($this->id($parameters, 'status_id'));
        if (!$status || !in_array($status->getState(), $closing ? ['closed'] : ['open', 'closed'], true)) {
            throw new InvalidArgumentException('Select a supported ticket status.');
        }
        return $status;
    }

    private function assertSuccess($result, array $errors, $action)
    {
        if (!$result) {
            $message = $errors['err'] ?? reset($errors);
            throw new RuntimeException("$action failed" . (is_string($message)
                ? ': ' . strip_tags($message) : '.'));
        }
    }

    private function ticketStatus(array $parameters)
    {
        $status = $this->status($parameters);
        $ticket = $this->ticket($parameters, Ticket::PERM_CLOSE);
        $errors = [];
        $this->assertSuccess($ticket->setStatus($status, $this->text($parameters, 'comments'), $errors), $errors, 'Status change');
        return ['ticket_id' => $ticket->getId(), 'status_id' => $ticket->getStatusId()];
    }

    private function reply(array $parameters, $closing)
    {
        $ticket = $this->ticket($parameters, Ticket::PERM_REPLY);
        if (isset($parameters['staff_id']) && $this->id($parameters, 'staff_id') !== (int) $this->agent->getId()) {
            throw new InvalidArgumentException('The reply author must match the key’s assigned agent.');
        }
        if ($closing && !$ticket->checkStaffPerm($this->agent, Ticket::PERM_CLOSE)) {
            throw new RuntimeException('This agent cannot close the ticket.');
        }
        $status = $closing ? $this->status($parameters, true) : null;
        $body = ThreadEntryBody::clean($this->text($parameters, 'body', true));
        if (!$body) {
            throw new InvalidArgumentException('A reply message is required.');
        }
        $errors = [];
        $this->assertSuccess(db_query('START TRANSACTION'), [], 'Begin reply transaction');
        try {
            $entry = $ticket->postReply([
                'response' => $body, 'reply-to' => 'none', 'ccs' => [],
            ], $errors, false, false);
            $this->assertSuccess($entry, $errors, 'Reply');
            if ($status) {
                $this->assertSuccess($ticket->setStatus($status, '', $errors), $errors, 'Close');
            }
            $this->assertSuccess(db_query('COMMIT'), [], 'Commit reply transaction');
        } catch (Throwable $e) {
            db_query('ROLLBACK');
            throw $e;
        }
        return $ticket->getId();
    }

    private function assign(array $parameters)
    {
        $ticket = $this->ticket($parameters, Ticket::PERM_ASSIGN);
        $staff = isset($parameters['staff_id']);
        if ($staff === isset($parameters['team_id'])) {
            throw new InvalidArgumentException('Specify one staff_id or team_id.');
        }
        $assignee = ($staff ? 's' : 't') . $this->id($parameters, $staff ? 'staff_id' : 'team_id');
        $form = AssignmentForm::instantiate(['assignee' => $assignee, 'comments' => $this->text($parameters, 'comments')]);
        $errors = [];
        $valid = $form->isValid();
        $this->assertSuccess($valid, $form->errors(), 'Assignment validation');
        $this->assertSuccess($ticket->assign($form, $errors, false), $errors, 'Assignment');
        return ['ticket_id' => $ticket->getId(), 'staff_id' => $ticket->getStaffId(), 'team_id' => $ticket->getTeamId()];
    }

    private function transfer(array $parameters)
    {
        $ticket = $this->ticket($parameters, Ticket::PERM_TRANSFER);
        $form = new TransferForm(['dept' => $this->id($parameters, 'dept_id'), 'comments' => $this->text($parameters, 'comments')]);
        $errors = [];
        $this->assertSuccess($form->isValid() && $ticket->transfer($form, $errors, false), $errors, 'Transfer');
        return ['ticket_id' => $ticket->getId(), 'dept_id' => $ticket->getDeptId()];
    }

    private function addNote(array $parameters)
    {
        $ticket = $this->ticket($parameters, Ticket::PERM_REPLY);
        $errors = [];
        $note = $ticket->postNote([
            'note' => $this->text($parameters, 'body', true),
            'title' => $this->text($parameters, 'title'),
            'staffId' => $this->agent->getId(),
        ], $errors, $this->agent, false);
        $this->assertSuccess($note, $errors, 'Internal note');
        return ['ticket_id' => $ticket->getId(), 'entry_id' => $note->getId()];
    }

    private function updateField(array $parameters)
    {
        $ticket = $this->ticket($parameters, Ticket::PERM_EDIT);
        $fieldId = $this->id($parameters, 'field_id');
        $field = $ticket->getField($fieldId);
        if (!$field || !$field->isEditableToStaff() || !array_key_exists('value', $parameters)) {
            throw new InvalidArgumentException('Select an editable field and supply a value.');
        }
        $form = $field->getEditForm();
        $form->setSource([
            $form->getField('field')->getFormName() => $parameters['value'],
            'comments' => $this->text($parameters, 'comments'),
        ]);
        $errors = [];
        $valid = $form->isValid();
        $this->assertSuccess($valid, $form->errors(), 'Field validation');
        $this->assertSuccess($ticket->updateField($form, $errors), $errors, 'Field update');
        return ['ticket_id' => $ticket->getId(), 'field_id' => $fieldId];
    }

    private function createTicket(array $parameters)
    {
        $fields = $parameters['fields'] ?? [];
        unset($parameters['fields']);
        $required = ['title', 'subject', 'user_id', 'priority_id', 'status_id', 'dept_id', 'sla_id', 'topic_id'];
        Helper::checkRequest(['parameters' => $parameters], $required);
        if (!is_array($fields) || ($fields && array_is_list($fields))) {
            throw new InvalidArgumentException('fields must be an object keyed by field name.');
        }

        $user = User::lookup($this->id($parameters, 'user_id'));
        if (!$user || !($email = $user->getDefaultEmailAddress())) {
            throw new InvalidArgumentException('Choose a user with a primary email address.');
        }

        $topic = Topic::lookup($this->id($parameters, 'topic_id'));
        if (!$topic || !$topic->isActive()) {
            throw new InvalidArgumentException('Choose an active help topic.');
        }

        $dept = Dept::lookup($this->id($parameters, 'dept_id'));
        $role = $dept && $dept->isActive() ? $this->agent->getRole($dept) : null;
        if (!$role || !$role->hasPerm(Ticket::PERM_CREATE)) {
            throw new RuntimeException('This agent cannot create tickets in the selected department.');
        }

        $title = $this->text($parameters, 'title', true);
        $subject = $this->text($parameters, 'subject', true);
        $vars = [
            'uid' => $user->getId(),
            'name' => (string) $user->getName(),
            'email' => (string) $email,
            'subject' => $subject,
            'message' => new TextThreadEntryBody($subject),
            'topicId' => $topic->getId(),
            'deptId' => $dept->getId(),
            'statusId' => $this->status($parameters)->getId(),
            'priorityId' => $this->id($parameters, 'priority_id'),
            'slaId' => Helper::unsignedInteger($parameters['sla_id']),
            'source' => 'API',
        ];
        $allowed = [];
        foreach ($topic->getForms() as $form) {
            foreach ($form->getFields() as $field) {
                $name = $field->get('name');
                if ($name && $field->isEnabled() && $field->isVisibleToStaff()
                    && !in_array($name, ['subject', 'message', 'priority'], true)) {
                    $allowed[$name] = $field->getId();
                }
            }
        }
        foreach ($fields as $name => $value) {
            if (!isset($allowed[$name])) {
                throw new InvalidArgumentException("Unknown or unavailable ticket field: $name.");
            }
            if (!is_scalar($value) && (!is_array($value) || !array_is_list($value)
                || array_filter($value, 'is_scalar') !== $value)) {
                throw new InvalidArgumentException("Invalid value for ticket field: $name.");
            }
            // Use the form's field ID so custom names cannot override workflow options.
            $vars[$allowed[$name]] = $value;
        }

        $errors = [];
        $this->assertSuccess(db_query('START TRANSACTION'), [], 'Begin ticket creation');
        try {
            $ticket = Ticket::create($vars, $errors, 'API', false, false);
            $this->assertSuccess($ticket, $errors, 'Ticket creation');
            $entry = $ticket->getThreadEntries(['M'])->order_by('id')->first();
            $this->assertSuccess($entry, [], 'Create the initial ticket message');
            if ($entry->getTitle() !== $title) {
                $entry->title = $title;
                $this->assertSuccess($entry->save(), [], 'Save the initial message title');
            }
            $this->assertSuccess(db_query('COMMIT'), [], 'Commit ticket creation');
        } catch (Throwable $e) {
            db_query('ROLLBACK');
            throw $e;
        }
        return $ticket->getId();
    }

    private function topicFields(array $parameters)
    {
        $topic = Topic::lookup($this->id($parameters, 'topic_id'));
        if (!$topic || !$topic->isActive()) {
            throw new RuntimeException('Help topic unavailable.');
        }

        $forms = [];
        foreach ($topic->getForms() as $form) {
            $fields = [];
            foreach ($form->getFields() as $field) {
                if ($field->isEnabled()) {
                    $fields[] = [
                        'id' => $field->getId(),
                        'name' => $field->get('name'),
                        'label' => $field->getLabel(),
                        'type' => $field->get('type'),
                        'required_for_users' => $field->isRequiredForUsers(),
                        'required_for_staff' => $field->isRequiredForStaff(),
                        'required_to_close' => $field->isRequiredForClose(),
                    ];
                }
            }
            $forms[] = ['id' => $form->getId(), 'title' => $form->get('title'), 'fields' => $fields];
        }
        return ['topic_id' => $topic->getId(), 'forms' => $forms];
    }

    private function directory($query, array $parameters)
    {
        [$rows, $page, $limit] = $this->page($query, $parameters);
        $items = [];
        foreach ($rows as $entry) {
            $items[] = ['id' => $entry->getId(), 'name' => (string) $entry->getName()];
        }
        return $this->result($items, $page, $limit);
    }

    private function createTask(array $parameters)
    {
        $ticket = $this->ticket($parameters);
        $dept = $ticket->getDept();
        if (!$dept || !($role = $this->agent->getRole($dept)) || !$role->hasPerm(Task::PERM_CREATE)) {
            throw new RuntimeException('This agent cannot create tasks in the ticket department.');
        }
        $form = TaskForm::getInstance();
        $form->setSource([
            'title' => $this->text($parameters, 'title', true),
            'description' => $this->text($parameters, 'body', true),
        ]);
        $this->assertSuccess($form->isValid(), [], 'Task form validation');
        $task = Task::create([
            'object_id' => $ticket->getId(),
            'object_type' => ObjectModel::OBJECT_TYPE_TICKET,
            'default_formdata' => $form->getClean(),
            'internal_formdata' => ['dept_id' => $dept->getId(), 'assignee' => null, 'duedate' => null],
            'description' => $form->getField('description')->getClean(),
            'staffId' => $this->agent->getId(),
            'poster' => $this->agent,
            'ip_address' => $_SERVER['REMOTE_ADDR'],
        ]);
        $this->assertSuccess($task, [], 'Task creation');
        return ['task_id' => $task->getId(), 'ticket_id' => $ticket->getId()];
    }

    private function taskStatus(array $parameters)
    {
        $task = Task::lookup($this->id($parameters, 'task_id'));
        $state = $this->text($parameters, 'status', true);
        if (!in_array($state, ['open', 'closed'], true)) {
            throw new InvalidArgumentException('Task status must be open or closed.');
        }
        $permission = $state === 'open' ? Task::PERM_CREATE : Task::PERM_CLOSE;
        if (!$task || !$task->checkStaffPerm($this->agent, $permission)) {
            throw new RuntimeException('Task unavailable for this agent or operation.');
        }
        $errors = [];
        $this->assertSuccess($task->setStatus($state, $this->text($parameters, 'comments'), $errors), $errors, 'Task status change');
        return ['task_id' => $task->getId(), 'status' => $state];
    }
}
