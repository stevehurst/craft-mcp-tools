<?php

namespace foundbrand\mcptools\prompts;

use Mcp\Capability\Attribute\McpPrompt;

final class GuidePrompts
{
    #[McpPrompt(name: 'found_content_health_analysis', description: 'Summarize entry counts, drafts, and how fresh each section is.')]
    public function contentHealth(?string $section = null): array
    {
        return $this->messages('Review content health'.($section ? " for the {$section} section" : '').'. Call found_count_entries grouped by status and section, then found_list_drafts. Report stale sections and how many drafts are waiting.');
    }

    #[McpPrompt(name: 'found_content_audit', description: 'Audit structure, required fields, and obvious content gaps.')]
    public function contentAudit(string $section): array
    {
        return $this->messages("Audit the {$section} section. Call found_describe_entry_schema, then found_list_entries with a small limit. Note empty required-looking fields and inconsistent titles.");
    }

    #[McpPrompt(name: 'found_debug_content_issue', description: 'Debug a content problem with schema, the entry payload, and recent errors.')]
    public function debugContent(string $section, ?string $slug = null): array
    {
        $target = $slug ? "the {$section}/{$slug} entry" : "the {$section} section";

        return $this->messages("Debug {$target}. Read found_describe_entry_schema and found_get_entry. If the install allows it, also call found_get_last_error. Explain the likely cause before changing anything.");
    }

    #[McpPrompt(name: 'found_create_entry_guide', description: 'Explain how to create a draft in a section.')]
    public function createGuide(string $section): array
    {
        return $this->messages("Explain how to create a {$section} entry. Call found_describe_entry_schema first. Writes land as drafts unless write mode is live. Show a sample found_create_entry payload using natural keys for relations.");
    }

    #[McpPrompt(name: 'found_query_entries_guide', description: 'Show the efficient way to query a section.')]
    public function queryGuide(string $section): array
    {
        return $this->messages("Show how to query the {$section} section with found_list_entries and found_count_entries. Prefer filters over loading every entry.");
    }

    #[McpPrompt(name: 'found_bulk_entry_operations', description: 'Plan a safe bulk update that stays in drafts.')]
    public function bulkGuide(string $section): array
    {
        return $this->messages("Plan a bulk update for {$section}. List matching entries, then found_update_entry one at a time so each change is a reviewable draft. Do not publish unless asked.");
    }

    #[McpPrompt(name: 'found_review_pending_drafts', description: 'Walk the pending draft queue.')]
    public function reviewDrafts(): array
    {
        return $this->messages('Call found_list_drafts and summarize each draft: section, title, author, and control panel link. Do not publish unless asked.');
    }

    #[McpPrompt(name: 'found_explore_section_schema', description: 'Walk a section, its entry types, and fields.')]
    public function exploreSection(string $section): array
    {
        return $this->messages("Explore the {$section} schema with found_list_sections and found_describe_entry_schema. Explain each field kind in plain language.");
    }

    #[McpPrompt(name: 'found_field_usage_analysis', description: 'Find where a field handle is used.')]
    public function fieldUsage(string $handle): array
    {
        return $this->messages("Find where the {$handle} field is used. Call found_list_fields and found_describe_entry_schema for the sections that include it.");
    }

    #[McpPrompt(name: 'found_explore_content_model', description: 'Give an overview of the whole content model.')]
    public function exploreModel(): array
    {
        $craft = \Craft::$app->getVersion();

        return $this->messages("Give a content-model overview of this Craft {$craft} install. Call found_list_sections, found_list_fields, found_list_volumes, and found_list_sites. Keep it short enough to scan.");
    }

    /**
     * @return list<array{role: string, content: string}>
     */
    private function messages(string $content): array
    {
        return [['role' => 'user', 'content' => $content]];
    }
}
