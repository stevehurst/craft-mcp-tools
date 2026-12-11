<?php

namespace foundbrand\mcptools\tools;

use craft\elements\db\EntryQuery;
use craft\elements\Entry;
use craft\elements\User;
use craft\models\Section;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Exception\ToolCallException;
use Mcp\Schema\ToolAnnotations;
use foundbrand\mcptools\attributes\ToolMeta;
use foundbrand\mcptools\elements\EntryReader;
use foundbrand\mcptools\elements\EntryWriter;
use foundbrand\mcptools\McpTools;
use foundbrand\mcptools\services\Activity;
use foundbrand\mcptools\support\CallContext;
use foundbrand\mcptools\support\Page;

final class EntryTools
{
    public function __construct(
        private readonly EntryReader $reader = new EntryReader(),
        private readonly EntryWriter $writer = new EntryWriter(),
    ) {}

    #[McpTool(name: 'craft_list_entries', description: 'List entries. Relations come back as natural keys. Filter by section, type, status, site, search, slug, or author username. Omit status (or pass "any") to include every status (same as the control panel Entries index); pass status: "live" for live only.', annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true))]
    #[ToolMeta(category: 'content')]
    public function listEntries(
        ?string $section = null,
        ?string $type = null,
        #[Schema(description: 'Entry status: live, pending, expired, disabled, or "any". Omitted lists every status.')]
        ?string $status = null,
        ?string $site = null,
        ?string $search = null,
        ?string $slug = null,
        ?string $author = null,
        int $limit = 25,
        int $offset = 0,
    ): array {
        return Activity::run('craft_list_entries', function () use ($section, $type, $status, $site, $search, $slug, $author, $limit, $offset) {
            $limit = Page::limit($limit);
            $offset = Page::offset($offset);
            $query = $this->query($section, $type, $status, $site, $search, $slug, $author);
            $total = (int) (clone $query)->count();
            $entries = $query->limit($limit)->offset($offset)->all();

            return Page::make(array_map(fn (Entry $entry) => $this->reader->summarize($entry), $entries), $total, $limit, $offset, 'entries');
        });
    }

    #[McpTool(name: 'craft_count_entries', description: 'Count entries with the same filters as craft_list_entries. Optional groupBy: status, section, type, or site. Omit status (or pass "any") to count every status.', annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true))]
    #[ToolMeta(category: 'content')]
    public function countEntries(
        ?string $section = null,
        ?string $type = null,
        #[Schema(description: 'Entry status: live, pending, expired, disabled, or "any". Omitted counts every status.')]
        ?string $status = null,
        ?string $site = null,
        ?string $search = null,
        ?string $groupBy = null,
    ): array {
        return Activity::run('craft_count_entries', function () use ($section, $type, $status, $site, $search, $groupBy) {
            $query = $this->query($section, $type, $status, $site, $search, null, null);
            if ($groupBy === null || $groupBy === '') {
                return ['total' => (int) $query->count()];
            }

            $groups = [];
            foreach ($query->limit(1000)->all() as $entry) {
                if (!$entry instanceof Entry) {
                    continue;
                }
                $key = match ($groupBy) {
                    'status' => (string) $entry->getStatus(),
                    'section' => (string) $entry->getSection()?->handle,
                    'type' => (string) $entry->getType()?->handle,
                    'site' => (string) $entry->getSite()?->handle,
                    default => throw new ToolCallException('groupBy must be status, section, type, or site.'),
                };
                $groups[$key] = ($groups[$key] ?? 0) + 1;
            }

            return ['groupBy' => $groupBy, 'groups' => $groups, 'total' => array_sum($groups)];
        });
    }

    #[McpTool(name: 'craft_get_entry', description: 'Get one entry by id or by section + slug, in the same field shape craft_create_entry and craft_update_entry accept.', annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true))]
    #[ToolMeta(category: 'content')]
    public function getEntry(?int $id = null, ?string $section = null, ?string $slug = null, ?string $site = null): array
    {
        return Activity::run('craft_get_entry', function () use ($id, $section, $slug, $site) {
            $entry = $this->one($id, $section, $slug, $site);

            return ['found' => true, 'entry' => $this->reader->summarize($entry)];
        });
    }

    #[McpTool(name: 'craft_describe_entry_schema', description: 'Describe a section entry type: each field handle, kind, and the input shape craft_create_entry expects.', annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true))]
    #[ToolMeta(category: 'schema')]
    public function describeEntrySchema(string $section, ?string $type = null): array
    {
        return Activity::run('craft_describe_entry_schema', function () use ($section, $type) {
            $model = \Craft::$app->getEntries()->getSectionByHandle($section);
            if (!$model instanceof Section) {
                throw new ToolCallException("Unknown section {$section}.");
            }

            $types = [];
            foreach ($model->getEntryTypes() as $entryType) {
                if ($type !== null && $type !== '' && $entryType->handle !== $type) {
                    continue;
                }
                $fields = [];
                $layout = $entryType->getFieldLayout();
                foreach ($layout?->getCustomFields() ?? [] as $field) {
                    $fields[] = [
                        'handle' => $field->handle,
                        'name' => $field->name,
                        'kind' => $this->kind($field::class),
                        'required' => $field->required,
                        'instructions' => $field->instructions ?: null,
                        'input' => $this->inputHint($field::class),
                    ];
                }
                $types[] = [
                    'handle' => $entryType->handle,
                    'name' => $entryType->name,
                    'hasTitleField' => $entryType->hasTitleField,
                    'fields' => $fields,
                ];
            }

            return [
                'section' => $model->handle,
                'entryTypes' => $types,
                'writeMode' => McpTools::settings()->entryWriteMode,
                'notes' => 'Relations accept an id or a natural key such as {section, slug}, {volume, filename}, {group, slug}, or {username}. Matrix blocks are edited with craft_create_nested_entry and craft_move_nested_entry.',
            ];
        });
    }

    #[McpTool(name: 'craft_list_drafts', description: 'List unpublished drafts, newest first, with control panel links.', annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true))]
    #[ToolMeta(category: 'content')]
    public function listDrafts(?string $section = null, int $limit = 25): array
    {
        return Activity::run('craft_list_drafts', function () use ($section, $limit) {
            $query = Entry::find()->drafts()->status(null)->orderBy(['dateUpdated' => \SORT_DESC]);
            if ($section) {
                $query->section($section);
            }
            $limit = Page::limit($limit);
            $total = (int) (clone $query)->count();
            $entries = $query->limit($limit)->all();

            return Page::make(array_map(fn (Entry $entry) => $this->reader->summarize($entry, false), $entries), $total, $limit, 0, 'drafts');
        });
    }

    #[McpTool(name: 'craft_list_revisions', description: 'List saved revisions for an entry, newest first. Pass a revisionNum to craft_revert_entry to restore one.', annotations: new ToolAnnotations(readOnlyHint: true, idempotentHint: true))]
    #[ToolMeta(category: 'content')]
    public function listRevisions(int $id, int $limit = 20): array
    {
        return Activity::run('craft_list_revisions', function () use ($id, $limit) {
            $entry = $this->one($id, null, null, null);
            $canonicalId = $entry->getCanonicalId();
            $query = Entry::find()->revisionOf($canonicalId)->status(null)->orderBy(['dateCreated' => \SORT_DESC]);
            $limit = Page::limit($limit, 50);
            $revisions = [];
            foreach ($query->limit($limit)->all() as $revision) {
                if (!$revision instanceof Entry) {
                    continue;
                }
                $revisions[] = [
                    'id' => $revision->id,
                    'revisionId' => $revision->revisionId,
                    'revisionNum' => $revision->revisionNum,
                    'title' => $revision->title,
                    'dateCreated' => $revision->dateCreated?->format(\DATE_ATOM),
                    'revisionNotes' => $revision->revisionNotes ?? null,
                ];
            }

            return ['count' => \count($revisions), 'revisions' => $revisions];
        });
    }

    #[McpTool(name: 'craft_create_entry', description: 'Create an entry. Saves a reviewable draft unless entry write mode is live. Pass section, optional type, title, slug, site, and fields.', annotations: new ToolAnnotations(destructiveHint: true))]
    #[ToolMeta(category: 'content', dangerous: true)]
    public function createEntry(string $section, ?string $type = null, ?string $title = null, ?string $slug = null, ?string $site = null, #[Schema(type: 'object', additionalProperties: true)] ?array $fields = null, ?bool $draft = null): array
    {
        return Activity::run('craft_create_entry', fn () => $this->writer->create([
            'section' => $section,
            'type' => $type,
            'title' => $title,
            'slug' => $slug,
            'site' => $site,
            'fields' => $fields ?? [],
            'draft' => $draft,
        ]));
    }

    #[McpTool(name: 'craft_update_entry', description: 'Update an entry by id. A live entry is edited on a new draft unless write mode is live. Pass expectedDateUpdated to refuse a stale write.', annotations: new ToolAnnotations(destructiveHint: true))]
    #[ToolMeta(category: 'content', dangerous: true)]
    public function updateEntry(int $id, ?string $title = null, ?string $slug = null, ?string $site = null, #[Schema(type: 'object', additionalProperties: true)] ?array $fields = null, ?string $expectedDateUpdated = null): array
    {
        return Activity::run('craft_update_entry', fn () => $this->writer->update([
            'id' => $id,
            'title' => $title,
            'slug' => $slug,
            'site' => $site,
            'fields' => $fields,
            'expectedDateUpdated' => $expectedDateUpdated,
        ]));
    }

    #[McpTool(name: 'craft_publish_entry', description: 'Apply a draft to its canonical entry, or enable a disabled entry.', annotations: new ToolAnnotations(destructiveHint: true))]
    #[ToolMeta(category: 'content', dangerous: true)]
    public function publishEntry(int $id, ?string $site = null): array
    {
        return Activity::run('craft_publish_entry', fn () => $this->writer->publish($id, $site));
    }

    #[McpTool(name: 'craft_revert_entry', description: 'Restore an entry’s content from one of its revisions (see craft_list_revisions for revisionNum). Changes the live entry right away, like the control panel’s revert; Craft saves it as a new revision, so it can be undone.', annotations: new ToolAnnotations(destructiveHint: true))]
    #[ToolMeta(category: 'content', dangerous: true)]
    public function revertEntry(int $id, int $revisionNum): array
    {
        return Activity::run('craft_revert_entry', fn () => $this->writer->revert($id, $revisionNum));
    }

    #[McpTool(name: 'craft_delete_entry', description: 'Move an entry to the trash. It can be restored from the control panel.', annotations: new ToolAnnotations(destructiveHint: true))]
    #[ToolMeta(category: 'content', dangerous: true)]
    public function deleteEntry(int $id, ?string $site = null): array
    {
        return Activity::run('craft_delete_entry', fn () => $this->writer->delete($id, $site));
    }

    #[McpTool(name: 'craft_duplicate_entry', description: 'Duplicate an entry as an unpublished draft you can review before publishing.', annotations: new ToolAnnotations(destructiveHint: true))]
    #[ToolMeta(category: 'content', dangerous: true)]
    public function duplicateEntry(int $id, ?string $site = null, ?string $title = null, #[Schema(type: 'object', additionalProperties: true)] ?array $fields = null): array
    {
        return Activity::run('craft_duplicate_entry', fn () => $this->writer->duplicate($id, $site, array_filter([
            'title' => $title,
            'fields' => $fields,
        ], static fn ($value) => $value !== null)));
    }

    #[McpTool(name: 'craft_copy_entry_to_site', description: 'Copy an entry’s field values onto another site as a draft. This does not machine-translate.', annotations: new ToolAnnotations(destructiveHint: true))]
    #[ToolMeta(category: 'content', dangerous: true)]
    public function copyEntryToSite(int $id, string $site): array
    {
        return Activity::run('craft_copy_entry_to_site', fn () => $this->writer->copyToSite($id, $site));
    }

    #[McpTool(name: 'craft_create_nested_entry', description: 'Add one Matrix block to an entry field. The owner is drafted first when write mode is draft.', annotations: new ToolAnnotations(destructiveHint: true))]
    #[ToolMeta(category: 'content', dangerous: true)]
    public function createNestedEntry(int $ownerId, string $field, string $type, #[Schema(type: 'object', additionalProperties: true)] ?array $fields = null, ?string $site = null): array
    {
        return Activity::run('craft_create_nested_entry', fn () => $this->writer->addNested($ownerId, $field, $type, $fields ?? [], $site));
    }

    #[McpTool(name: 'craft_move_nested_entry', description: 'Move one Matrix block to a 1-based sort position.', annotations: new ToolAnnotations(destructiveHint: true))]
    #[ToolMeta(category: 'content', dangerous: true)]
    public function moveNestedEntry(int $id, int $position): array
    {
        return Activity::run('craft_move_nested_entry', fn () => $this->writer->moveNested($id, $position));
    }

    private function query(?string $section, ?string $type, ?string $status, ?string $site, ?string $search, ?string $slug, ?string $author): EntryQuery
    {
        $query = Entry::find()->drafts(false)->orderBy(['dateUpdated' => \SORT_DESC]);
        if ($section) {
            $query->section($section);
        }
        if ($type) {
            $query->type($type);
        }
        // Omit status or "any" → every status (align with craft_count_entries / CP Entries index).
        // Pass status: "live" for the previous live-only default.
        $query->status($status === null || $status === '' || $status === 'any' ? null : $status);
        if ($site) {
            $query->site($site);
        }
        if ($search) {
            $query->search($search);
        }
        if ($slug) {
            $query->slug($slug);
        }
        if ($author) {
            $user = User::find()->username($author)->one();
            $query->authorId($user?->id ?? 0);
        }

        return $query;
    }

    private function one(?int $id, ?string $section, ?string $slug, ?string $site): Entry
    {
        $query = Entry::find()->status(null)->drafts(null);
        if ($id) {
            $query->id($id);
        } elseif ($section && $slug) {
            $query->section($section)->slug($slug);
        } else {
            throw new ToolCallException('Pass id, or section and slug.');
        }
        if ($site) {
            $query->site($site);
        }

        $entry = $query->one();
        if (!$entry instanceof Entry) {
            throw new ToolCallException('No entry matched.');
        }

        return $entry;
    }


    private function kind(string $class): string
    {
        return match (true) {
            str_contains($class, 'PlainText') => 'text',
            str_contains($class, 'Matrix') => 'matrix',
            str_contains($class, 'Assets') => 'assets',
            str_contains($class, 'Entries') => 'entries',
            str_contains($class, 'Categories') => 'categories',
            str_contains($class, 'Tags') => 'tags',
            str_contains($class, 'Users') => 'users',
            str_contains($class, 'Lightswitch') => 'boolean',
            str_contains($class, 'Number') => 'number',
            str_contains($class, 'Date') => 'date',
            str_contains($class, 'Dropdown'), str_contains($class, 'RadioButtons') => 'option',
            str_contains($class, 'Checkboxes'), str_contains($class, 'MultiSelect') => 'options',
            str_contains($class, 'Table') => 'table',
            str_contains($class, 'Link') => 'link',
            default => substr($class, strrpos($class, '\\') + 1),
        };
    }

    private function inputHint(string $class): string
    {
        return match ($this->kind($class)) {
            'text', 'number', 'link' => 'string',
            'boolean' => 'true or false',
            'date' => 'ISO-8601 datetime',
            'option' => 'one of the field’s option values',
            'options' => 'array of option values',
            'entries' => '{section, slug} or an id',
            'assets' => '{volume, filename} or an id',
            'categories' => '{group, slug} or an id',
            'users' => '{username} or an id',
            'tags' => '{group, title} or an id',
            'matrix' => 'use craft_create_nested_entry with a block type handle',
            'table' => 'array of row objects',
            default => 'the value Craft stores for this field',
        };
    }
}
