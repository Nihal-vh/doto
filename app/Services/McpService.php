<?php
declare(strict_types=1);

/**
 * DOTO Model Context Protocol (MCP) Service
 * Implements JSON-RPC 2.0 methods (`initialize`, `ping`, `tools/list`, `tools/call`)
 * exposing full Read, Create, Edit, and Delete tools for Gemini & MCP clients.
 */

function getMcpToolsCatalog(): array
{
    $emptyObj = ['type' => 'object', 'properties' => new stdClass()];

    return [
        [
            'name' => 'get_workspace_overview',
            'description' => 'Get a complete snapshot of the user\'s DOTO workspace: today\'s, overdue, and tomorrow\'s tasks, active projects with next actions & part counts, active short/long-shot goals with metric progress, pinned/recent ideas, active reading books, and current learning roadmap.',
            'inputSchema' => $emptyObj,
        ],
        [
            'name' => 'search_workspace',
            'description' => 'Search across tasks, projects, hardware parts, goals, ideas, readings, and learning items by keyword.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'query' => ['type' => 'string', 'description' => 'Search keyword or phrase'],
                ],
                'required' => ['query'],
            ],
        ],
        [
            'name' => 'list_tasks',
            'description' => 'List daily tasks/todos filtered by time window or project.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'filter' => ['type' => 'string', 'enum' => ['today', 'tomorrow', 'overdue', 'upcoming', 'all'], 'description' => 'Preset filter (default: today)'],
                    'date' => ['type' => 'string', 'description' => 'Specific YYYY-MM-DD date (overrides filter)'],
                    'project_id' => ['type' => 'string', 'description' => 'Optional project ID filter'],
                    'include_completed' => ['type' => 'boolean', 'description' => 'Include completed tasks (default: true)'],
                ],
            ],
        ],
        [
            'name' => 'create_task',
            'description' => 'Create a new task/todo for today or any target date, optionally linked to a project.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'title' => ['type' => 'string', 'description' => 'Actionable task title'],
                    'target_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD (defaults to today)'],
                    'priority' => ['type' => 'string', 'enum' => ['low', 'medium', 'high'], 'description' => 'Priority (default: medium)'],
                    'project_id' => ['type' => 'string', 'description' => 'Optional linked project ID'],
                    'notes' => ['type' => 'string', 'description' => 'Optional notes'],
                ],
                'required' => ['title'],
            ],
        ],
        [
            'name' => 'update_task',
            'description' => 'Edit an existing task (mark completed/uncompleted, rename, reschedule date, change priority, notes, or linked project).',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'description' => 'Task ID'],
                    'title' => ['type' => 'string'],
                    'completed' => ['type' => 'boolean'],
                    'target_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                    'priority' => ['type' => 'string', 'enum' => ['low', 'medium', 'high']],
                    'project_id' => ['type' => 'string'],
                    'notes' => ['type' => 'string'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'delete_task',
            'description' => 'Delete a task by ID.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'description' => 'Task ID'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'list_projects',
            'description' => 'List own/personal, freelance client, and company projects (software, hardware, research) with milestone/part counts and next actions.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'enum' => ['all', 'in_progress', 'paused', 'completed', 'idea'], 'description' => 'Filter by status (default: all)'],
                    'project_type' => ['type' => 'string', 'enum' => ['all', 'software', 'hardware', 'research', 'other'], 'description' => 'Filter by project type (default: all)'],
                    'project_scope' => ['type' => 'string', 'enum' => ['all', 'personal', 'freelance', 'company'], 'description' => 'Filter by scope: personal (own), freelance, or company (default: all)'],
                ],
            ],
        ],
        [
            'name' => 'get_project',
            'description' => 'Get full project details: continuity notes, immediate next action, milestones with tasks, hardware collecting parts (BOM), and work session history.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'description' => 'Project ID'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'create_project',
            'description' => 'Create a new personal (own), freelance client, or company project (software, hardware, or research).',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'name' => ['type' => 'string', 'description' => 'Project name'],
                    'project_type' => ['type' => 'string', 'enum' => ['software', 'hardware', 'research', 'other'], 'description' => 'Project type (default: software)'],
                    'project_scope' => ['type' => 'string', 'enum' => ['personal', 'freelance', 'company'], 'description' => 'Who the project belongs to: personal (own), freelance, or company (default: personal)'],
                    'client_name' => ['type' => 'string', 'description' => 'Optional client or company name'],
                    'status' => ['type' => 'string', 'enum' => ['in_progress', 'idea', 'paused', 'completed'], 'description' => 'Status (default: in_progress)'],
                    'priority' => ['type' => 'string', 'enum' => ['low', 'medium', 'high']],
                    'category' => ['type' => 'string'],
                    'description' => ['type' => 'string'],
                    'resume_next_action' => ['type' => 'string'],
                    'continuity_notes' => ['type' => 'string'],
                ],
                'required' => ['name'],
            ],
        ],
        [
            'name' => 'update_project',
            'description' => 'Update a project\'s name, scope (personal/freelance/company), client_name, type, status, priority, description, immediate next action, or continuity notes.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'description' => 'Project ID'],
                    'name' => ['type' => 'string'],
                    'project_type' => ['type' => 'string', 'enum' => ['software', 'hardware', 'research', 'other']],
                    'project_scope' => ['type' => 'string', 'enum' => ['personal', 'freelance', 'company']],
                    'client_name' => ['type' => 'string'],
                    'status' => ['type' => 'string', 'enum' => ['in_progress', 'idea', 'paused', 'completed']],
                    'priority' => ['type' => 'string', 'enum' => ['low', 'medium', 'high']],
                    'category' => ['type' => 'string'],
                    'description' => ['type' => 'string'],
                    'resume_next_action' => ['type' => 'string'],
                    'continuity_notes' => ['type' => 'string'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'log_project_session',
            'description' => 'Log a work session on a project and update its next action pointer and last worked timestamp.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'project_id' => ['type' => 'string'],
                    'summary' => ['type' => 'string', 'description' => 'What was accomplished'],
                    'next_action' => ['type' => 'string', 'description' => 'Immediate next action for next session'],
                    'next_session_notes' => ['type' => 'string'],
                    'duration_minutes' => ['type' => 'integer'],
                ],
                'required' => ['project_id', 'summary'],
            ],
        ],
        [
            'name' => 'add_project_part',
            'description' => 'Add a hardware component/part to a project\'s Collecting Parts (BOM) list.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'project_id' => ['type' => 'string'],
                    'name' => ['type' => 'string', 'description' => 'Part name (e.g. ESP32-S3, BME280, LiPo 3.7V)'],
                    'quantity' => ['type' => 'integer', 'description' => 'Quantity needed (default: 1)'],
                    'status' => ['type' => 'string', 'enum' => ['needed', 'ordered', 'collected'], 'description' => 'Procurement status (default: needed)'],
                    'price' => ['type' => 'string', 'description' => 'Estimated cost or price label'],
                    'url' => ['type' => 'string', 'description' => 'Purchase or datasheet URL'],
                    'notes' => ['type' => 'string'],
                ],
                'required' => ['project_id', 'name'],
            ],
        ],
        [
            'name' => 'update_project_part',
            'description' => 'Update a hardware project part\'s status (needed, ordered, collected), quantity, price, url, or notes.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'description' => 'Part ID'],
                    'name' => ['type' => 'string'],
                    'quantity' => ['type' => 'integer'],
                    'status' => ['type' => 'string', 'enum' => ['needed', 'ordered', 'collected']],
                    'price' => ['type' => 'string'],
                    'url' => ['type' => 'string'],
                    'notes' => ['type' => 'string'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'add_milestone',
            'description' => 'Create a milestone inside a project, optionally with initial task titles.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'project_id' => ['type' => 'string'],
                    'title' => ['type' => 'string'],
                    'description' => ['type' => 'string'],
                    'target_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                ],
                'required' => ['project_id', 'title'],
            ],
        ],
        [
            'name' => 'list_goals',
            'description' => 'List short-shot and long-shot goals with measurable metric values (e.g. weight gain kg), steps/parts checklists, and linked project.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'horizon' => ['type' => 'string', 'enum' => ['all', 'short', 'long'], 'description' => 'Filter short-shot or long-shot (default: all)'],
                    'status' => ['type' => 'string', 'enum' => ['all', 'active', 'achieved', 'paused'], 'description' => 'Filter status (default: active)'],
                ],
            ],
        ],
        [
            'name' => 'create_goal',
            'description' => 'Create a short-shot or long-shot goal with optional measurable start/current/target metric (e.g. weight gain from 58 to 68 kg) and linked project.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'title' => ['type' => 'string'],
                    'horizon' => ['type' => 'string', 'enum' => ['short', 'long'], 'description' => 'short or long (default: short)'],
                    'category' => ['type' => 'string', 'enum' => ['health', 'hardware', 'career', 'finance', 'learning', 'personal', 'general']],
                    'start_value' => ['type' => 'number'],
                    'current_value' => ['type' => 'number'],
                    'target_value' => ['type' => 'number'],
                    'unit' => ['type' => 'string', 'description' => 'e.g. kg, lbs, %, $, km'],
                    'target_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                    'description' => ['type' => 'string'],
                    'project_id' => ['type' => 'string'],
                ],
                'required' => ['title'],
            ],
        ],
        [
            'name' => 'update_goal',
            'description' => 'Update a goal (log new current_value like weight kg, edit title/target/horizon/status/description). Automatically marks achieved when target is reached.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'description' => 'Goal ID'],
                    'title' => ['type' => 'string'],
                    'horizon' => ['type' => 'string', 'enum' => ['short', 'long']],
                    'status' => ['type' => 'string', 'enum' => ['active', 'achieved', 'paused']],
                    'current_value' => ['type' => 'number'],
                    'target_value' => ['type' => 'number'],
                    'unit' => ['type' => 'string'],
                    'target_date' => ['type' => 'string'],
                    'description' => ['type' => 'string'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'add_goal_item',
            'description' => 'Add a checklist step or required part inside a goal.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'goal_id' => ['type' => 'string'],
                    'title' => ['type' => 'string'],
                    'item_type' => ['type' => 'string', 'enum' => ['step', 'part'], 'description' => 'step or part (default: step)'],
                    'quantity' => ['type' => 'integer'],
                ],
                'required' => ['goal_id', 'title'],
            ],
        ],
        [
            'name' => 'toggle_goal_item',
            'description' => 'Mark a goal checklist step/part as completed or incomplete.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'description' => 'Goal item ID'],
                    'completed' => ['type' => 'boolean'],
                ],
                'required' => ['id', 'completed'],
            ],
        ],
        [
            'name' => 'list_ideas',
            'description' => 'List captured ideas from the Ideas Scratchpad.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'category' => ['type' => 'string', 'enum' => ['all', 'app', 'hardware', 'content', 'business', 'life', 'general']],
                    'stage' => ['type' => 'string', 'enum' => ['all', 'spark', 'exploring', 'ready']],
                ],
            ],
        ],
        [
            'name' => 'create_idea',
            'description' => 'Capture a new idea in the Ideas Scratchpad.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'title' => ['type' => 'string'],
                    'content' => ['type' => 'string', 'description' => 'Freeform notes or details'],
                    'category' => ['type' => 'string', 'enum' => ['app', 'hardware', 'content', 'business', 'life', 'general']],
                    'stage' => ['type' => 'string', 'enum' => ['spark', 'exploring', 'ready']],
                    'is_pinned' => ['type' => 'boolean'],
                ],
                'required' => ['title'],
            ],
        ],
        [
            'name' => 'update_idea',
            'description' => 'Edit an existing idea (title, content, category, stage, or pinned state).',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'description' => 'Idea ID'],
                    'title' => ['type' => 'string'],
                    'content' => ['type' => 'string'],
                    'category' => ['type' => 'string', 'enum' => ['app', 'hardware', 'content', 'business', 'life', 'general']],
                    'stage' => ['type' => 'string', 'enum' => ['spark', 'exploring', 'ready']],
                    'is_pinned' => ['type' => 'boolean'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'promote_idea',
            'description' => 'Promote an idea into a Task for today, a Short-Shot Goal, or a Project.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'description' => 'Idea ID'],
                    'target' => ['type' => 'string', 'enum' => ['todo', 'goal', 'project'], 'description' => 'Destination entity type'],
                ],
                'required' => ['id', 'target'],
            ],
        ],
        [
            'name' => 'list_readings',
            'description' => 'List books and reading items with page progress and goals.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'enum' => ['all', 'reading', 'to_read', 'completed'], 'description' => 'Filter status (default: all)'],
                ],
            ],
        ],
        [
            'name' => 'add_reading',
            'description' => 'Add a new book or article to the Readings library.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'title' => ['type' => 'string'],
                    'author' => ['type' => 'string'],
                    'format' => ['type' => 'string', 'enum' => ['book', 'ebook', 'article', 'paper']],
                    'status' => ['type' => 'string', 'enum' => ['reading', 'to_read', 'completed']],
                    'total_pages' => ['type' => 'integer'],
                    'current_page' => ['type' => 'integer'],
                    'next_reading_goal' => ['type' => 'string'],
                ],
                'required' => ['title'],
            ],
        ],
        [
            'name' => 'update_reading',
            'description' => 'Update reading progress (current_page, total_pages, status, next_reading_goal).',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'description' => 'Reading item ID'],
                    'current_page' => ['type' => 'integer'],
                    'total_pages' => ['type' => 'integer'],
                    'status' => ['type' => 'string', 'enum' => ['reading', 'to_read', 'completed']],
                    'next_reading_goal' => ['type' => 'string'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'list_learning',
            'description' => 'List learning roadmaps along with their ordered step-by-step topics, phases, key concepts, resources, and progress metrics.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'enum' => ['all', 'not_started', 'in_progress', 'completed', 'paused', 'archived']],
                ],
            ],
        ],
        [
            'name' => 'get_learning_roadmap',
            'description' => 'Get a single learning roadmap with all ordered step-by-step topics, phases, milestones, key concepts, estimated times, resources, and current next step.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'description' => 'Learning roadmap ID'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'create_learning_roadmap',
            'description' => 'Create a new step-by-step learning roadmap, optionally including ordered phases/topics, key concepts, milestones, estimated times, and starter resources in one call.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'title' => ['type' => 'string', 'description' => 'Roadmap title (e.g. Distributed Systems in Go)'],
                    'category' => ['type' => 'string', 'description' => 'Domain or category (e.g. Backend Engineering, Embedded Systems)'],
                    'description' => ['type' => 'string', 'description' => 'Overall learning objective and scope'],
                    'status' => ['type' => 'string', 'enum' => ['not_started', 'in_progress', 'completed', 'paused', 'archived']],
                    'topics' => [
                        'type' => 'array',
                        'description' => 'Optional ordered list of step-by-step learning topics/modules',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'phase' => ['type' => 'string', 'description' => 'Phase/stage name (e.g. Phase 1: Foundations)'],
                                'title' => ['type' => 'string', 'description' => 'Step/topic title'],
                                'description' => ['type' => 'string', 'description' => 'What to learn or build in this step'],
                                'key_concepts' => ['type' => 'string', 'description' => 'Newline- or comma-separated subtopics/checklist items'],
                                'estimated_time' => ['type' => 'string', 'description' => 'Optional time estimate (e.g. 2h, 3 days, 1 week)'],
                                'is_milestone' => ['type' => 'boolean', 'description' => 'True if this step is a major checkpoint/project'],
                                'order_index' => ['type' => 'integer', 'description' => '1-based or 0-based order position'],
                                'resources' => [
                                    'type' => 'array',
                                    'items' => [
                                        'type' => 'object',
                                        'properties' => [
                                            'title' => ['type' => 'string'],
                                            'type' => ['type' => 'string', 'enum' => ['video', 'article', 'book', 'course', 'documentation', 'project']],
                                            'url' => ['type' => 'string'],
                                        ],
                                        'required' => ['title'],
                                    ],
                                ],
                            ],
                            'required' => ['title'],
                        ],
                    ],
                ],
                'required' => ['title'],
            ],
        ],
        [
            'name' => 'update_learning_roadmap',
            'description' => 'Update a learning roadmap\'s title, description, category, or status.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'description' => 'Learning roadmap ID'],
                    'title' => ['type' => 'string'],
                    'description' => ['type' => 'string'],
                    'category' => ['type' => 'string'],
                    'status' => ['type' => 'string', 'enum' => ['not_started', 'in_progress', 'completed', 'paused', 'archived']],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'delete_learning_roadmap',
            'description' => 'Delete a learning roadmap and all of its topics and resources.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'description' => 'Learning roadmap ID'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'add_learning_topic',
            'description' => 'Add a single step-by-step topic/module to an existing learning roadmap (prefer create_learning_roadmap or add_learning_topics instead of calling this in parallel when adding multiple topics).',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'learning_id' => ['type' => 'string', 'description' => 'Target learning roadmap ID'],
                    'title' => ['type' => 'string', 'description' => 'Step/topic title'],
                    'phase' => ['type' => 'string', 'description' => 'Phase/stage label (e.g. Phase 2: Concurrency)'],
                    'description' => ['type' => 'string', 'description' => 'Detailed notes or learning goal for this step'],
                    'key_concepts' => ['type' => 'string', 'description' => 'Newline- or comma-separated key subtopics to master'],
                    'estimated_time' => ['type' => 'string', 'description' => 'Estimated duration (e.g. 2h, 4 days)'],
                    'is_milestone' => ['type' => 'boolean', 'description' => 'Mark as a milestone project/checkpoint'],
                    'order_index' => ['type' => 'integer', 'description' => 'Optional sort position (defaults to appending at the end)'],
                    'allow_duplicate' => ['type' => 'boolean', 'description' => 'Allow inserting even if the same phase+title already exists (default: false)'],
                    'resources' => [
                        'type' => 'array',
                        'description' => 'Optional resources to attach to this step',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'title' => ['type' => 'string'],
                                'type' => ['type' => 'string', 'enum' => ['video', 'article', 'book', 'course', 'documentation', 'project']],
                                'url' => ['type' => 'string'],
                            ],
                            'required' => ['title'],
                        ],
                    ],
                ],
                'required' => ['learning_id', 'title'],
            ],
        ],
        [
            'name' => 'add_learning_topics',
            'description' => 'Bulk-add multiple ordered step-by-step topics (and optional resources) to an existing learning roadmap in a single atomic transaction. Use this instead of parallel add_learning_topic calls.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'learning_id' => ['type' => 'string', 'description' => 'Target learning roadmap ID'],
                    'replace_existing' => ['type' => 'boolean', 'description' => 'If true, deletes existing topics on this roadmap before inserting the new list (default: false)'],
                    'skip_duplicates' => ['type' => 'boolean', 'description' => 'Skip topics whose phase + title already exist on this roadmap (default: true)'],
                    'topics' => [
                        'type' => 'array',
                        'description' => 'Ordered list of step-by-step topics to insert atomically',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'phase' => ['type' => 'string', 'description' => 'Phase/stage label (e.g. Module 1: Fundamentals)'],
                                'title' => ['type' => 'string', 'description' => 'Step/topic title'],
                                'description' => ['type' => 'string'],
                                'key_concepts' => ['type' => 'string', 'description' => 'Newline- or comma-separated subtopics'],
                                'estimated_time' => ['type' => 'string'],
                                'is_milestone' => ['type' => 'boolean'],
                                'order_index' => ['type' => 'integer'],
                                'resources' => [
                                    'type' => 'array',
                                    'items' => [
                                        'type' => 'object',
                                        'properties' => [
                                            'title' => ['type' => 'string'],
                                            'type' => ['type' => 'string', 'enum' => ['video', 'article', 'book', 'course', 'documentation', 'project']],
                                            'url' => ['type' => 'string'],
                                        ],
                                        'required' => ['title'],
                                    ],
                                ],
                            ],
                            'required' => ['title'],
                        ],
                    ],
                ],
                'required' => ['learning_id', 'topics'],
            ],
        ],
        [
            'name' => 'update_learning_topic',
            'description' => 'Update a learning topic/step: mark completed/incomplete, edit title/phase/notes/key_concepts/estimated_time/milestone flag, or change order_index.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'description' => 'Learning topic ID'],
                    'title' => ['type' => 'string'],
                    'phase' => ['type' => 'string'],
                    'description' => ['type' => 'string'],
                    'key_concepts' => ['type' => 'string'],
                    'estimated_time' => ['type' => 'string'],
                    'is_milestone' => ['type' => 'boolean'],
                    'order_index' => ['type' => 'integer'],
                    'completed' => ['type' => 'boolean'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'delete_learning_topic',
            'description' => 'Delete a topic/step (and its attached resources) from a learning roadmap.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'description' => 'Learning topic ID'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'add_learning_resource',
            'description' => 'Attach a study resource (video, course, article, docs, book, or project) to a learning topic.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'topic_id' => ['type' => 'string', 'description' => 'Target learning topic ID'],
                    'title' => ['type' => 'string'],
                    'type' => ['type' => 'string', 'enum' => ['video', 'article', 'book', 'course', 'documentation', 'project']],
                    'url' => ['type' => 'string'],
                    'order_index' => ['type' => 'integer'],
                ],
                'required' => ['topic_id', 'title'],
            ],
        ],
        [
            'name' => 'update_learning_resource',
            'description' => 'Update a learning resource\'s completion status, video timestamp (seconds), title, type, URL, or order_index.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'description' => 'Learning resource ID'],
                    'title' => ['type' => 'string'],
                    'type' => ['type' => 'string', 'enum' => ['video', 'article', 'book', 'course', 'documentation', 'project']],
                    'url' => ['type' => 'string'],
                    'completed' => ['type' => 'boolean'],
                    'last_timestamp_seconds' => ['type' => 'integer'],
                    'order_index' => ['type' => 'integer'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'delete_learning_resource',
            'description' => 'Delete a resource from a learning topic.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'description' => 'Learning resource ID'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'list_habits',
            'description' => 'List daily recurring habits (e.g. wake up at 5 AM), their check-in status for a date, streaks, and recent missed logs with reasons.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'date' => ['type' => 'string', 'description' => 'YYYY-MM-DD (defaults to today)'],
                ],
            ],
        ],
        [
            'name' => 'create_habit',
            'description' => 'Create a new daily recurring habit / non-negotiable routine.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'title' => ['type' => 'string', 'description' => 'e.g. Wake up at 5:00 AM'],
                    'target_time' => ['type' => 'string', 'description' => 'Optional target time or cue like 05:00 AM'],
                    'category' => ['type' => 'string', 'enum' => ['morning', 'health', 'focus', 'learning', 'routine']],
                ],
                'required' => ['title'],
            ],
        ],
        [
            'name' => 'log_habit',
            'description' => 'Log a daily habit as done or missed for a given date. Include miss_reason whenever status is missed.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'habit_id' => ['type' => 'string', 'description' => 'Habit ID'],
                    'date' => ['type' => 'string', 'description' => 'YYYY-MM-DD (defaults to today)'],
                    'status' => ['type' => 'string', 'enum' => ['done', 'missed']],
                    'miss_reason' => ['type' => 'string', 'description' => 'Required when status is missed: why it was missed'],
                ],
                'required' => ['habit_id', 'status'],
            ],
        ],
        [
            'name' => 'list_sleep_logs',
            'description' => 'List recent night bedtime logs and the user\'s target bedtime.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'limit' => ['type' => 'integer', 'description' => 'Max nights to return (default: 14)'],
                ],
            ],
        ],
        [
            'name' => 'log_sleep_time',
            'description' => 'Log bedtime (and optional wake_time) in 24h HH:MM for a given night.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'sleep_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD (defaults to tonight / logical night)'],
                    'bedtime' => ['type' => 'string', 'description' => '24h HH:MM (e.g. 22:45 or 00:15)'],
                    'wake_time' => ['type' => 'string', 'description' => 'Optional wake-up 24h HH:MM'],
                    'note' => ['type' => 'string'],
                ],
                'required' => ['bedtime'],
            ],
        ],
        [
            'name' => 'log_wakeup_time',
            'description' => 'Log wake-up time (HH:MM) for an open sleep log or specified night, calculating sleep duration.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'wake_time' => ['type' => 'string', 'description' => '24h HH:MM (e.g. 05:30)'],
                    'sleep_date' => ['type' => 'string', 'description' => 'Optional YYYY-MM-DD (defaults to open sleep log)'],
                ],
                'required' => ['wake_time'],
            ],
        ],
        [
            'name' => 'list_contacts',
            'description' => 'List stakeholders, clients, and collaborators filtered by context, linked project, or keyword.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'context' => ['type' => 'string', 'enum' => ['all', 'syntista', 'freelance', 'college', 'personal']],
                    'project_id' => ['type' => 'string'],
                    'search' => ['type' => 'string'],
                ],
            ],
        ],
        [
            'name' => 'create_contact',
            'description' => 'Create a stakeholder/collaborator contact, optionally linked to a project.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'name' => ['type' => 'string'],
                    'role' => ['type' => 'string', 'description' => 'e.g. Co-founder, Client, Hospital Admin, Intern'],
                    'context' => ['type' => 'string', 'enum' => ['syntista', 'freelance', 'college', 'personal']],
                    'phone_or_handle' => ['type' => 'string'],
                    'project_id' => ['type' => 'string'],
                    'notes' => ['type' => 'string'],
                    'last_contacted' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                ],
                'required' => ['name'],
            ],
        ],
        [
            'name' => 'update_contact',
            'description' => 'Update an existing contact (role, context, handle, project_id, notes, last_contacted).',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string'],
                    'name' => ['type' => 'string'],
                    'role' => ['type' => 'string'],
                    'context' => ['type' => 'string', 'enum' => ['syntista', 'freelance', 'college', 'personal']],
                    'phone_or_handle' => ['type' => 'string'],
                    'project_id' => ['type' => 'string'],
                    'notes' => ['type' => 'string'],
                    'last_contacted' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'delete_contact',
            'description' => 'Delete a contact by ID.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'list_ledger',
            'description' => 'List INR personal finance income, expenses, and receivables with computed summary totals and optional account/month/category/project filters.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'type' => ['type' => 'string', 'enum' => ['all', 'income', 'expense', 'receivable']],
                    'status' => ['type' => 'string', 'enum' => ['all', 'paid', 'pending']],
                    'project_id' => ['type' => 'string'],
                    'account_id' => ['type' => 'string'],
                    'month' => ['type' => 'string', 'description' => 'Optional YYYY-MM filter'],
                ],
            ],
        ],
        [
            'name' => 'create_ledger_entry',
            'description' => 'Log an INR personal finance expense, income, or receivable entry, optionally linked to an account/wallet, payment method, and project.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'type' => ['type' => 'string', 'enum' => ['income', 'expense', 'receivable']],
                    'amount_inr' => ['type' => 'number'],
                    'category' => ['type' => 'string', 'description' => 'e.g. Food & Dining, Transport & Fuel, Bills & Recharges, Subscriptions, Shopping, Salary / Stipend, Freelance Milestone, Hosting/Infra'],
                    'title' => ['type' => 'string'],
                    'account_id' => ['type' => 'string', 'description' => 'Optional finance account/wallet ID'],
                    'payment_method' => ['type' => 'string', 'enum' => ['upi', 'bank', 'cash', 'card', 'wallet', 'other']],
                    'project_id' => ['type' => 'string'],
                    'status' => ['type' => 'string', 'enum' => ['paid', 'pending']],
                    'entry_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD (defaults to today)'],
                    'notes' => ['type' => 'string'],
                ],
                'required' => ['type', 'amount_inr', 'category', 'title'],
            ],
        ],
        [
            'name' => 'update_ledger_entry',
            'description' => 'Update an expense/income/ledger entry (status, amount_inr, entry_date, category, title, account_id, payment_method, project_id, notes).',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string'],
                    'type' => ['type' => 'string', 'enum' => ['income', 'expense', 'receivable']],
                    'status' => ['type' => 'string', 'enum' => ['paid', 'pending']],
                    'amount_inr' => ['type' => 'number'],
                    'category' => ['type' => 'string'],
                    'title' => ['type' => 'string'],
                    'account_id' => ['type' => 'string'],
                    'payment_method' => ['type' => 'string', 'enum' => ['upi', 'bank', 'cash', 'card', 'wallet', 'other']],
                    'project_id' => ['type' => 'string'],
                    'entry_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                    'notes' => ['type' => 'string'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'delete_ledger_entry',
            'description' => 'Delete a ledger/finance entry by ID.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'list_finance_accounts',
            'description' => 'List personal finance accounts/wallets (bank, UPI, cash, card, savings) along with live computed INR balances.',
            'inputSchema' => $emptyObj,
        ],
        [
            'name' => 'create_finance_account',
            'description' => 'Create a personal finance account/wallet (e.g. HDFC Savings, UPI / GPay, Cash Wallet).',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'name' => ['type' => 'string'],
                    'account_type' => ['type' => 'string', 'enum' => ['bank', 'upi', 'cash', 'card', 'savings', 'other']],
                    'opening_balance' => ['type' => 'number'],
                    'is_default' => ['type' => 'boolean'],
                    'notes' => ['type' => 'string'],
                ],
                'required' => ['name'],
            ],
        ],
        [
            'name' => 'delete_finance_account',
            'description' => 'Delete a personal finance account by ID.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'list_finance_budgets',
            'description' => 'List monthly spending budgets and compare each against actual INR spending for the requested month.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'month' => ['type' => 'string', 'description' => 'Optional YYYY-MM (defaults to current month)'],
                ],
            ],
        ],
        [
            'name' => 'upsert_finance_budget',
            'description' => 'Create or update a monthly INR spending budget limit (use category="_monthly_overall_" for overall monthly budget or any category name).',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'category' => ['type' => 'string', 'description' => 'e.g. Food & Dining or _monthly_overall_'],
                    'month_key' => ['type' => 'string', 'description' => 'YYYY-MM or default (recurring)'],
                    'limit_inr' => ['type' => 'number'],
                ],
                'required' => ['limit_inr'],
            ],
        ],
        [
            'name' => 'search_vault',
            'description' => 'Search vault snippets (deploy commands, env vars, SQL snippets, credential refs, architecture notes) by keyword, type, or project.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'query' => ['type' => 'string', 'description' => 'Optional keyword matching title, tags, or content'],
                    'type' => ['type' => 'string', 'enum' => ['all', 'env_var', 'ssh_command', 'sql_snippet', 'credential_ref', 'architecture_note']],
                    'project_id' => ['type' => 'string'],
                ],
            ],
        ],
        [
            'name' => 'create_vault_snippet',
            'description' => 'Save a deploy command, env var reference, SQL snippet, or architecture note in the Vault.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'title' => ['type' => 'string'],
                    'type' => ['type' => 'string', 'enum' => ['env_var', 'ssh_command', 'sql_snippet', 'credential_ref', 'architecture_note']],
                    'project_id' => ['type' => 'string'],
                    'content' => ['type' => 'string'],
                    'tags' => ['type' => 'string', 'description' => 'Comma-separated tags e.g. hostinger,nginx,vps,r2'],
                ],
                'required' => ['title', 'type', 'content'],
            ],
        ],
        [
            'name' => 'update_vault_snippet',
            'description' => 'Update an existing vault snippet (title, type, project_id, content, tags).',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string'],
                    'title' => ['type' => 'string'],
                    'type' => ['type' => 'string', 'enum' => ['env_var', 'ssh_command', 'sql_snippet', 'credential_ref', 'architecture_note']],
                    'project_id' => ['type' => 'string'],
                    'content' => ['type' => 'string'],
                    'tags' => ['type' => 'string'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'delete_vault_snippet',
            'description' => 'Delete a vault snippet by ID.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'list_daily_logs',
            'description' => 'List recent daily reflection and energy journal logs, or fetch a specific YYYY-MM-DD date.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'limit' => ['type' => 'integer', 'description' => 'Max entries (default: 14)'],
                    'date' => ['type' => 'string', 'description' => 'Optional YYYY-MM-DD date'],
                ],
            ],
        ],
        [
            'name' => 'upsert_daily_log',
            'description' => 'Create or update today\'s (or a given date\'s) daily reflection and 1-5 energy score without duplicating entries.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'log_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD (defaults to today)'],
                    'energy_level' => ['type' => 'integer', 'description' => 'Energy score 1 (low) to 5 (peak)'],
                    'win_of_the_day' => ['type' => 'string'],
                    'blocker' => ['type' => 'string'],
                    'reflection' => ['type' => 'string'],
                ],
                'required' => ['energy_level'],
            ],
        ],
        [
            'name' => 'list_academic_items',
            'description' => 'List IGNOU BCA assignments, labs, exams, and re-registration items filtered by semester, status, or item_type.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'semester' => ['type' => 'integer', 'description' => 'Optional semester number (e.g. 1..6)'],
                    'status' => ['type' => 'string', 'enum' => ['all', 'pending', 'in_progress', 'submitted', 'completed', 'graded']],
                    'item_type' => ['type' => 'string', 'enum' => ['all', 'assignment', 'lab', 'exam', 're_registration']],
                ],
            ],
        ],
        [
            'name' => 'create_academic_item',
            'description' => 'Add an IGNOU BCA course deliverable (assignment, lab, exam, or re_registration).',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'course_code' => ['type' => 'string', 'description' => 'e.g. BCS-012, BCS-111, BCSL-013, BEGLA-136'],
                    'course_title' => ['type' => 'string'],
                    'semester' => ['type' => 'integer'],
                    'item_type' => ['type' => 'string', 'enum' => ['assignment', 'lab', 'exam', 're_registration']],
                    'due_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                    'status' => ['type' => 'string', 'enum' => ['pending', 'in_progress', 'submitted', 'completed', 'graded']],
                    'score' => ['type' => 'string'],
                    'notes' => ['type' => 'string'],
                ],
                'required' => ['course_code', 'item_type'],
            ],
        ],
        [
            'name' => 'update_academic_item',
            'description' => 'Update an academic tracker item (status, score, due_date, course_title, semester, notes).',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string'],
                    'course_code' => ['type' => 'string'],
                    'course_title' => ['type' => 'string'],
                    'semester' => ['type' => 'integer'],
                    'item_type' => ['type' => 'string', 'enum' => ['assignment', 'lab', 'exam', 're_registration']],
                    'due_date' => ['type' => 'string'],
                    'status' => ['type' => 'string', 'enum' => ['pending', 'in_progress', 'submitted', 'completed', 'graded']],
                    'score' => ['type' => 'string'],
                    'notes' => ['type' => 'string'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'delete_academic_item',
            'description' => 'Delete an academic tracker item by ID.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'list_maintenance_logs',
            'description' => 'List vehicle and hardware asset maintenance logs (Honda Dio, Ather 450X, laptops) or filter upcoming due services.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'asset_name' => ['type' => 'string'],
                    'upcoming_only' => ['type' => 'boolean', 'description' => 'Only return logs with next_due_date set, ordered soonest first'],
                ],
            ],
        ],
        [
            'name' => 'create_maintenance_log',
            'description' => 'Log a service/maintenance event for a vehicle or physical device.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'asset_name' => ['type' => 'string', 'description' => 'e.g. Honda Dio, Ather 450X, MacBook Pro M1 Pro'],
                    'service_type' => ['type' => 'string', 'description' => 'e.g. Engine Oil & Filter Change, Battery Health Check'],
                    'odometer_or_metric' => ['type' => 'string'],
                    'performed_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD (defaults to today)'],
                    'next_due_date' => ['type' => 'string', 'description' => 'Optional YYYY-MM-DD'],
                    'cost_inr' => ['type' => 'number'],
                    'notes' => ['type' => 'string'],
                ],
                'required' => ['asset_name', 'service_type'],
            ],
        ],
        [
            'name' => 'update_maintenance_log',
            'description' => 'Update an existing maintenance log entry.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string'],
                    'asset_name' => ['type' => 'string'],
                    'service_type' => ['type' => 'string'],
                    'odometer_or_metric' => ['type' => 'string'],
                    'performed_date' => ['type' => 'string'],
                    'next_due_date' => ['type' => 'string'],
                    'cost_inr' => ['type' => 'number'],
                    'notes' => ['type' => 'string'],
                ],
                'required' => ['id'],
            ],
        ],
        [
            'name' => 'delete_maintenance_log',
            'description' => 'Delete a maintenance log entry by ID.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string'],
                ],
                'required' => ['id'],
            ],
        ],
    ];
}

/**
 * Decode JSON stringified payloads (handles single or double JSON-encoded arguments from MCP bridges).
 */
function mcpDecodeJsonIfString(mixed $raw): mixed
{
    for ($pass = 0; $pass < 2 && is_string($raw); $pass++) {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }
        $first = $trimmed[0];
        if ($first !== '[' && $first !== '{' && $first !== '"') {
            break;
        }
        $decoded = json_decode($trimmed, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            break;
        }
        $raw = $decoded;
    }
    return $raw;
}

/**
 * Normalize topic arrays, module wrappers, stringified JSON arrays, or shorthand strings into flat ordered topic arrays.
 */
function mcpNormalizeTopicList(mixed $rawTopics, mixed $fallbackModules = null): array
{
    $source = $rawTopics !== null && $rawTopics !== '' && $rawTopics !== [] ? $rawTopics : $fallbackModules;
    $source = mcpDecodeJsonIfString($source);
    if ($source === null || $source === '' || $source === []) {
        return [];
    }
    if (!is_array($source)) {
        if (is_string($source)) {
            $lines = preg_split('/\r\n|\r|\n/', $source) ?: [];
            $out = [];
            foreach ($lines as $line) {
                $clean = trim(ltrim($line, "-*•0123456789.) \t"));
                if ($clean !== '') {
                    $out[] = ['title' => $clean];
                }
            }
            return $out;
        }
        return [];
    }

    // If an associative single topic object was passed instead of a list of topics, wrap it
    if (!array_is_list($source) && (isset($source['title']) || isset($source['name']) || isset($source['topic']) || isset($source['topics']))) {
        $source = [$source];
    }

    $flat = [];
    foreach ($source as $entry) {
        $entry = mcpDecodeJsonIfString($entry);
        if (is_string($entry)) {
            $clean = trim($entry);
            if ($clean === '') continue;
            $phase = null;
            $title = $clean;
            if (str_contains($clean, '::')) {
                [$pPart, $tPart] = explode('::', $clean, 2);
                if (trim($pPart) !== '' && trim($tPart) !== '') {
                    $phase = trim($pPart);
                    $title = trim($tPart);
                }
            }
            $flat[] = ['phase' => $phase, 'title' => $title];
            continue;
        }
        if (!is_array($entry)) {
            continue;
        }

        // Flatten nested module wrappers e.g. {"phase": "Module 1", "topics": [...]}
        $nestedChildren = $entry['topics'] ?? $entry['steps'] ?? $entry['items'] ?? null;
        $nestedChildren = mcpDecodeJsonIfString($nestedChildren);
        if (is_array($nestedChildren) && !empty($nestedChildren)) {
            $modPhase = trim((string)($entry['phase'] ?? $entry['module'] ?? $entry['title'] ?? $entry['name'] ?? ''));
            foreach (mcpNormalizeTopicList($nestedChildren) as $childTopic) {
                if (empty($childTopic['phase']) && $modPhase !== '') {
                    $childTopic['phase'] = $modPhase;
                }
                $flat[] = $childTopic;
            }
            continue;
        }

        $title = trim((string)($entry['title'] ?? $entry['name'] ?? $entry['topic'] ?? ''));
        if ($title === '') {
            continue;
        }
        $entry['title'] = $title;
        if (array_key_exists('resources', $entry)) {
            $decodedRes = mcpDecodeJsonIfString($entry['resources']);
            $entry['resources'] = is_array($decodedRes) ? $decodedRes : [];
        }
        $flat[] = $entry;
    }

    return $flat;
}

/**
 * Execute a DB write callback safely inside a transaction (supports nested safety).
 */
function mcpRunInTransaction(PDO $db, callable $fn): mixed
{
    $startedTx = false;
    if (!$db->inTransaction()) {
        $db->beginTransaction();
        $startedTx = true;
    }
    try {
        $result = $fn();
        if ($startedTx && $db->inTransaction()) {
            $db->commit();
        }
        return $result;
    } catch (Throwable $e) {
        if ($startedTx && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

/**
 * Check if a roadmap already has a topic matching the exact same phase + title (case-insensitive).
 */
function mcpFindExistingTopicByTitlePhase(PDO $db, string $learningId, string $title, ?string $phase): ?array
{
    $normTitle = mb_strtolower(trim($title));
    $normPhase = mb_strtolower(trim((string)($phase ?? '')));
    $stmt = $db->prepare('SELECT * FROM learning_topics WHERE learning_id = ?');
    $stmt->execute([$learningId]);
    foreach ($stmt->fetchAll() as $row) {
        if (mb_strtolower(trim((string)$row['title'])) === $normTitle && mb_strtolower(trim((string)($row['phase'] ?? ''))) === $normPhase) {
            return $row;
        }
    }
    return null;
}

/**
 * Normalize key_concepts from array or string into clean newline-delimited bullets.
 */
function mcpNormalizeKeyConcepts(mixed $raw): ?string
{
    $raw = mcpDecodeJsonIfString($raw);
    if (is_array($raw)) {
        $lines = array_values(array_filter(array_map(fn($v) => trim((string)$v), $raw), fn($v) => $v !== ''));
        return $lines ? implode("\n", $lines) : null;
    }
    $str = trim((string)$raw);
    return $str !== '' ? $str : null;
}

/**
 * Insert a learning topic and any optional starter resources in one helper.
 */
function mcpInsertLearningTopic(PDO $db, string $learningId, array $input, int $orderIndex, string $now): string
{
    $tid = Database::uuid();
    $phase = !empty($input['phase']) ? trim((string)$input['phase']) : null;
    $title = trim((string)($input['title'] ?? $input['name'] ?? $input['topic'] ?? ''));
    $description = !empty($input['description']) ? trim((string)$input['description']) : null;
    $keyConcepts = array_key_exists('key_concepts', $input) ? mcpNormalizeKeyConcepts($input['key_concepts']) : null;
    $estimatedTime = !empty($input['estimated_time']) ? trim((string)$input['estimated_time']) : null;
    $isMilestone = !empty($input['is_milestone']) ? 1 : 0;

    $db->prepare('INSERT INTO learning_topics (id, learning_id, phase, title, description, key_concepts, estimated_time, is_milestone, completed, order_index, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?)')
       ->execute([$tid, $learningId, $phase, $title, $description, $keyConcepts, $estimatedTime, $isMilestone, $orderIndex, $now, $now]);

    $rawResources = array_key_exists('resources', $input) ? mcpDecodeJsonIfString($input['resources']) : null;
    if (!empty($rawResources) && is_array($rawResources)) {
        $allowedTypes = ['video', 'article', 'book', 'course', 'documentation', 'project'];
        $resIdx = 1;
        foreach ($rawResources as $resInput) {
            $resInput = mcpDecodeJsonIfString($resInput);
            if (!is_array($resInput) || empty(trim((string)($resInput['title'] ?? '')))) {
                continue;
            }
            $rTitle = trim((string)$resInput['title']);
            $rType = in_array($resInput['type'] ?? '', $allowedTypes, true) ? (string)$resInput['type'] : 'video';
            $rUrl = !empty($resInput['url']) ? trim((string)$resInput['url']) : null;
            $rOrder = isset($resInput['order_index']) ? (int)$resInput['order_index'] : $resIdx;
            $db->prepare('INSERT INTO learning_resources (id, topic_id, title, type, url, completed, last_timestamp_seconds, order_index, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 0, 0, ?, ?, ?)')
               ->execute([Database::uuid(), $tid, $rTitle, $rType, $rUrl, $rOrder, $now, $now]);
            $resIdx++;
        }
    }

    return $tid;
}

/**
 * Hydrate a learning roadmap with ordered topics, resources, and step progress.
 */
function mcpHydrateLearningRoadmap(PDO $db, array $item): array
{
    $tStmt = $db->prepare('SELECT * FROM learning_topics WHERE learning_id = ? ORDER BY order_index ASC, created_at ASC');
    $tStmt->execute([$item['id']]);
    $topics = $tStmt->fetchAll();

    $totalTopics = count($topics);
    $completedTopics = 0;
    $totalResources = 0;
    $completedResources = 0;
    $currentTopic = null;

    foreach ($topics as $idx => &$topic) {
        $topic['step_number'] = $idx + 1;
        $topic['is_milestone'] = (int)($topic['is_milestone'] ?? 0) === 1;
        $topic['completed'] = (int)($topic['completed'] ?? 0) === 1;
        if ($topic['completed']) {
            $completedTopics++;
        } elseif ($currentTopic === null) {
            $currentTopic = ['id' => $topic['id'], 'title' => $topic['title'], 'phase' => $topic['phase'] ?? null, 'step_number' => $idx + 1];
        }

        $rStmt = $db->prepare('SELECT * FROM learning_resources WHERE topic_id = ? ORDER BY order_index ASC, created_at ASC');
        $rStmt->execute([$topic['id']]);
        $resources = $rStmt->fetchAll();
        foreach ($resources as &$res) {
            $res['completed'] = (int)($res['completed'] ?? 0) === 1;
            $totalResources++;
            if ($res['completed']) {
                $completedResources++;
            }
        }
        unset($res);
        $topic['resources'] = $resources;
    }
    unset($topic);

    $item['topics'] = $topics;
    $item['progress'] = [
        'total_topics' => $totalTopics,
        'completed_topics' => $completedTopics,
        'completion_percent' => $totalTopics > 0 ? (int)round(($completedTopics / $totalTopics) * 100) : 0,
        'total_resources' => $totalResources,
        'completed_resources' => $completedResources,
        'current_topic' => $currentTopic,
    ];

    return $item;
}

function executeMcpTool(PDO $db, array $user, string $name, array $args): array
{
    $userId = (string)$user['id'];
    $today = getTodayDate();
    $tomorrow = getTomorrowDate();
    $now = date('Y-m-d H:i:s');

    switch ($name) {
        case 'get_workspace_overview': {
            $todayTodos = $db->prepare('SELECT id, title, priority, completed, project_id, target_date FROM todos WHERE user_id = ? AND target_date = ? ORDER BY completed ASC, created_at ASC');
            $todayTodos->execute([$userId, $today]);

            $overdueTodos = $db->prepare('SELECT id, title, priority, target_date FROM todos WHERE user_id = ? AND target_date < ? AND completed = 0 ORDER BY target_date ASC');
            $overdueTodos->execute([$userId, $today]);

            $tomorrowTodos = $db->prepare('SELECT id, title, priority, completed, project_id FROM todos WHERE user_id = ? AND target_date = ? ORDER BY created_at ASC');
            $tomorrowTodos->execute([$userId, $tomorrow]);

            $projects = $db->prepare('
                SELECT p.id, p.name, p.project_type, p.status, p.priority, p.resume_next_action, p.last_worked_on,
                       (SELECT COUNT(*) FROM project_parts pp WHERE pp.project_id = p.id) as total_parts,
                       (SELECT COUNT(*) FROM project_parts pp WHERE pp.project_id = p.id AND pp.status = "collected") as collected_parts
                FROM projects p
                WHERE p.user_id = ? AND p.status = "in_progress"
                ORDER BY COALESCE(p.last_worked_on, p.updated_at) DESC LIMIT 10
            ');
            $projects->execute([$userId]);

            $goals = $db->prepare('SELECT id, title, horizon, category, status, start_value, current_value, target_value, unit, target_date FROM goals WHERE user_id = ? AND status = "active" ORDER BY updated_at DESC LIMIT 15');
            $goals->execute([$userId]);

            $ideas = $db->prepare('SELECT id, title, category, stage, is_pinned, content FROM ideas WHERE user_id = ? ORDER BY is_pinned DESC, updated_at DESC LIMIT 10');
            $ideas->execute([$userId]);

            $readings = $db->prepare('SELECT id, title, author, status, current_page, total_pages, next_reading_goal FROM reading_items WHERE user_id = ? AND status = "reading" ORDER BY updated_at DESC LIMIT 5');
            $readings->execute([$userId]);

            $learning = $db->prepare('
                SELECT l.id, l.title, l.category, l.status,
                       (SELECT COUNT(*) FROM learning_topics t WHERE t.learning_id = l.id) as total_topics,
                       (SELECT COUNT(*) FROM learning_topics t WHERE t.learning_id = l.id AND t.completed = 1) as completed_topics,
                       (SELECT t.title FROM learning_topics t WHERE t.learning_id = l.id AND t.completed = 0 ORDER BY t.order_index ASC, t.created_at ASC LIMIT 1) as current_topic_title,
                       (SELECT t.phase FROM learning_topics t WHERE t.learning_id = l.id AND t.completed = 0 ORDER BY t.order_index ASC, t.created_at ASC LIMIT 1) as current_topic_phase
                FROM learning_items l
                WHERE l.user_id = ? AND l.status = "in_progress"
                ORDER BY l.updated_at DESC
                LIMIT 5
            ');
            $learning->execute([$userId]);

            $habits = $db->prepare('SELECT h.id, h.title, h.target_time, h.category, l.status as today_status, l.miss_reason as today_miss_reason FROM habits h LEFT JOIN habit_logs l ON l.habit_id = h.id AND l.log_date = ? WHERE h.user_id = ? AND h.is_active = 1 ORDER BY h.created_at ASC');
            $habits->execute([$today, $userId]);

            $dailyStmt = $db->prepare('SELECT * FROM daily_logs WHERE user_id = ? ORDER BY log_date DESC LIMIT 1');
            $dailyStmt->execute([$userId]);

            $acadStmt = $db->prepare('SELECT id, course_code, course_title, semester, item_type, due_date, status FROM academic_tracker WHERE user_id = ? AND status IN ("pending", "in_progress") ORDER BY CASE WHEN due_date IS NULL THEN 1 ELSE 0 END, due_date ASC LIMIT 8');
            $acadStmt->execute([$userId]);

            $maintStmt = $db->prepare('SELECT id, asset_name, service_type, next_due_date, odometer_or_metric FROM maintenance_logs WHERE user_id = ? AND next_due_date IS NOT NULL ORDER BY next_due_date ASC LIMIT 6');
            $maintStmt->execute([$userId]);

            $ledgerAllStmt = $db->prepare('SELECT type, status, amount_inr FROM ledger_entries WHERE user_id = ?');
            $ledgerAllStmt->execute([$userId]);
            $ledgerSum = ['total_income_inr' => 0.0, 'total_expense_inr' => 0.0, 'pending_receivables_inr' => 0.0, 'net_inr' => 0.0];
            foreach ($ledgerAllStmt->fetchAll() as $lr) {
                $amt = (float)$lr['amount_inr'];
                if ($lr['type'] === 'income') {
                    $ledgerSum['total_income_inr'] += $amt;
                } elseif ($lr['type'] === 'expense') {
                    $ledgerSum['total_expense_inr'] += $amt;
                } elseif ($lr['type'] === 'receivable') {
                    if ($lr['status'] === 'paid') {
                        $ledgerSum['total_income_inr'] += $amt;
                    } else {
                        $ledgerSum['pending_receivables_inr'] += $amt;
                    }
                }
            }
            $ledgerSum['total_income_inr'] = round($ledgerSum['total_income_inr'], 2);
            $ledgerSum['total_expense_inr'] = round($ledgerSum['total_expense_inr'], 2);
            $ledgerSum['pending_receivables_inr'] = round($ledgerSum['pending_receivables_inr'], 2);
            $ledgerSum['net_inr'] = round($ledgerSum['total_income_inr'] - $ledgerSum['total_expense_inr'], 2);

            return [
                'user' => ['name' => $user['name'], 'email' => $user['email']],
                'dates' => ['today' => $today, 'tomorrow' => $tomorrow],
                'today_tasks' => $todayTodos->fetchAll(),
                'overdue_tasks' => $overdueTodos->fetchAll(),
                'tomorrow_tasks' => $tomorrowTodos->fetchAll(),
                'today_habits' => $habits->fetchAll(),
                'active_projects' => $projects->fetchAll(),
                'active_goals' => $goals->fetchAll(),
                'recent_ideas' => $ideas->fetchAll(),
                'active_readings' => $readings->fetchAll(),
                'active_learning' => $learning->fetchAll(),
                'latest_daily_log' => $dailyStmt->fetch() ?: null,
                'ledger_summary' => $ledgerSum,
                'upcoming_academic_items' => $acadStmt->fetchAll(),
                'upcoming_maintenance' => $maintStmt->fetchAll(),
            ];
        }

        case 'search_workspace': {
            $q = trim((string)($args['query'] ?? ''));
            if ($q === '') {
                throw new InvalidArgumentException('query is required.');
            }
            $like = '%' . $q . '%';

            $tasks = $db->prepare('SELECT id, title, target_date, completed, priority FROM todos WHERE user_id = ? AND (title LIKE ? OR notes LIKE ?) ORDER BY target_date DESC LIMIT 15');
            $tasks->execute([$userId, $like, $like]);

            $projects = $db->prepare('SELECT id, name, project_type, status, resume_next_action FROM projects WHERE user_id = ? AND (name LIKE ? OR description LIKE ? OR continuity_notes LIKE ?) LIMIT 15');
            $projects->execute([$userId, $like, $like, $like]);

            $parts = $db->prepare('SELECT pp.id, pp.project_id, pp.name, pp.quantity, pp.status, pp.price FROM project_parts pp INNER JOIN projects p ON pp.project_id = p.id WHERE p.user_id = ? AND (pp.name LIKE ? OR pp.notes LIKE ?) LIMIT 20');
            $parts->execute([$userId, $like, $like]);

            $goals = $db->prepare('SELECT id, title, horizon, category, status, current_value, target_value, unit FROM goals WHERE user_id = ? AND (title LIKE ? OR description LIKE ?) LIMIT 15');
            $goals->execute([$userId, $like, $like]);

            $ideas = $db->prepare('SELECT id, title, category, stage, is_pinned, content FROM ideas WHERE user_id = ? AND (title LIKE ? OR content LIKE ?) LIMIT 15');
            $ideas->execute([$userId, $like, $like]);

            $readings = $db->prepare('SELECT id, title, author, status, current_page, total_pages FROM reading_items WHERE user_id = ? AND (title LIKE ? OR author LIKE ?) LIMIT 15');
            $readings->execute([$userId, $like, $like]);

            $roadmaps = $db->prepare('SELECT id, title, category, status, description FROM learning_items WHERE user_id = ? AND (title LIKE ? OR category LIKE ? OR description LIKE ?) LIMIT 15');
            $roadmaps->execute([$userId, $like, $like, $like]);

            $learningTopics = $db->prepare('SELECT lt.id, lt.learning_id, lt.phase, lt.title, lt.completed, lt.estimated_time, li.title as roadmap_title FROM learning_topics lt INNER JOIN learning_items li ON lt.learning_id = li.id WHERE li.user_id = ? AND (lt.title LIKE ? OR lt.phase LIKE ? OR lt.key_concepts LIKE ? OR lt.description LIKE ?) ORDER BY lt.order_index ASC LIMIT 20');
            $learningTopics->execute([$userId, $like, $like, $like, $like]);

            $contacts = $db->prepare('SELECT id, name, role, context, phone_or_handle, project_id, last_contacted FROM contacts WHERE user_id = ? AND (name LIKE ? OR role LIKE ? OR phone_or_handle LIKE ? OR notes LIKE ?) LIMIT 15');
            $contacts->execute([$userId, $like, $like, $like, $like]);

            $ledger = $db->prepare('SELECT id, type, amount_inr, category, title, status, entry_date FROM ledger_entries WHERE user_id = ? AND (title LIKE ? OR category LIKE ? OR notes LIKE ?) ORDER BY entry_date DESC LIMIT 15');
            $ledger->execute([$userId, $like, $like, $like]);

            $vault = $db->prepare('SELECT id, title, type, project_id, tags, content FROM vault_snippets WHERE user_id = ? AND (title LIKE ? OR tags LIKE ? OR content LIKE ?) LIMIT 15');
            $vault->execute([$userId, $like, $like, $like]);

            $academics = $db->prepare('SELECT id, course_code, course_title, semester, item_type, due_date, status, score FROM academic_tracker WHERE user_id = ? AND (course_code LIKE ? OR course_title LIKE ? OR notes LIKE ?) LIMIT 15');
            $academics->execute([$userId, $like, $like, $like]);

            $maintenance = $db->prepare('SELECT id, asset_name, service_type, odometer_or_metric, performed_date, next_due_date, cost_inr FROM maintenance_logs WHERE user_id = ? AND (asset_name LIKE ? OR service_type LIKE ? OR notes LIKE ?) ORDER BY performed_date DESC LIMIT 15');
            $maintenance->execute([$userId, $like, $like, $like]);

            return [
                'query' => $q,
                'tasks' => $tasks->fetchAll(),
                'projects' => $projects->fetchAll(),
                'project_parts' => $parts->fetchAll(),
                'goals' => $goals->fetchAll(),
                'ideas' => $ideas->fetchAll(),
                'readings' => $readings->fetchAll(),
                'learning_roadmaps' => $roadmaps->fetchAll(),
                'learning_topics' => $learningTopics->fetchAll(),
                'contacts' => $contacts->fetchAll(),
                'ledger_entries' => $ledger->fetchAll(),
                'vault_snippets' => $vault->fetchAll(),
                'academic_items' => $academics->fetchAll(),
                'maintenance_logs' => $maintenance->fetchAll(),
            ];
        }

        case 'list_tasks': {
            $filter = (string)($args['filter'] ?? 'today');
            $date = trim((string)($args['date'] ?? ''));
            $projectId = trim((string)($args['project_id'] ?? ''));
            $includeCompleted = !array_key_exists('include_completed', $args) || (bool)$args['include_completed'];

            $sql = 'SELECT t.*, p.name as project_name FROM todos t LEFT JOIN projects p ON t.project_id = p.id WHERE t.user_id = ?';
            $params = [$userId];

            if ($date !== '') {
                $sql .= ' AND t.target_date = ?';
                $params[] = $date;
            } elseif ($filter === 'today') {
                $sql .= ' AND t.target_date = ?';
                $params[] = $today;
            } elseif ($filter === 'tomorrow') {
                $sql .= ' AND t.target_date = ?';
                $params[] = $tomorrow;
            } elseif ($filter === 'overdue') {
                $sql .= ' AND t.target_date < ? AND t.completed = 0';
                $params[] = $today;
            } elseif ($filter === 'upcoming') {
                $sql .= ' AND t.target_date >= ?';
                $params[] = $today;
            }

            if ($projectId !== '') {
                $sql .= ' AND t.project_id = ?';
                $params[] = $projectId;
            }
            if (!$includeCompleted) {
                $sql .= ' AND t.completed = 0';
            }
            $sql .= ' ORDER BY t.completed ASC, t.target_date ASC, CASE WHEN t.priority = "high" THEN 0 ELSE 1 END, t.created_at ASC LIMIT 100';

            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            return ['tasks' => $stmt->fetchAll()];
        }

        case 'create_task': {
            $title = trim((string)($args['title'] ?? ''));
            if ($title === '') throw new InvalidArgumentException('title is required.');
            $targetDate = !empty($args['target_date']) ? (string)$args['target_date'] : $today;
            $priority = in_array($args['priority'] ?? '', ['low', 'medium', 'high'], true) ? (string)$args['priority'] : 'medium';
            $projectId = !empty($args['project_id']) ? (string)$args['project_id'] : null;
            $notes = !empty($args['notes']) ? trim((string)$args['notes']) : null;

            if ($projectId !== null) {
                $chk = $db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ?');
                $chk->execute([$projectId, $userId]);
                if (!$chk->fetch()) throw new InvalidArgumentException('Invalid project_id.');
            }

            $id = Database::uuid();
            $db->prepare('INSERT INTO todos (id, user_id, title, target_date, priority, project_id, notes, completed) VALUES (?, ?, ?, ?, ?, ?, ?, 0)')
               ->execute([$id, $userId, $title, $targetDate, $priority, $projectId, $notes]);

            $row = $db->prepare('SELECT * FROM todos WHERE id = ?');
            $row->execute([$id]);
            return ['created' => $row->fetch()];
        }

        case 'update_task': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('SELECT * FROM todos WHERE id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$id, $userId]);
            $existing = $stmt->fetch();
            if (!$existing) throw new InvalidArgumentException('Task not found.');

            $title = array_key_exists('title', $args) ? trim((string)$args['title']) : $existing['title'];
            if ($title === '') throw new InvalidArgumentException('title cannot be empty.');
            $completed = array_key_exists('completed', $args) ? (!empty($args['completed']) ? 1 : 0) : (int)$existing['completed'];
            $completedAt = $completed ? ($existing['completed_at'] ?: $now) : null;
            $targetDate = !empty($args['target_date']) ? (string)$args['target_date'] : $existing['target_date'];
            $priority = in_array($args['priority'] ?? '', ['low', 'medium', 'high'], true) ? (string)$args['priority'] : $existing['priority'];
            $projectId = array_key_exists('project_id', $args) ? (!empty($args['project_id']) ? (string)$args['project_id'] : null) : $existing['project_id'];
            $notes = array_key_exists('notes', $args) ? (trim((string)$args['notes']) ?: null) : $existing['notes'];

            $db->prepare('UPDATE todos SET title = ?, completed = ?, completed_at = ?, target_date = ?, priority = ?, project_id = ?, notes = ?, updated_at = ? WHERE id = ? AND user_id = ?')
               ->execute([$title, $completed, $completedAt, $targetDate, $priority, $projectId, $notes, $now, $id, $userId]);

            $stmt->execute([$id, $userId]);
            return ['updated' => $stmt->fetch()];
        }

        case 'delete_task': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('DELETE FROM todos WHERE id = ? AND user_id = ?');
            $stmt->execute([$id, $userId]);
            return ['deleted' => $stmt->rowCount() > 0, 'id' => $id];
        }

        case 'list_projects': {
            $status = (string)($args['status'] ?? 'all');
            $pType = (string)($args['project_type'] ?? 'all');
            $pScope = (string)($args['project_scope'] ?? 'all');

            $sql = '
                SELECT p.*,
                       (SELECT COUNT(*) FROM project_parts pp WHERE pp.project_id = p.id) as total_parts,
                       (SELECT COUNT(*) FROM project_parts pp WHERE pp.project_id = p.id AND pp.status = "collected") as collected_parts,
                       (SELECT COUNT(*) FROM milestones m WHERE m.project_id = p.id) as total_milestones
                FROM projects p WHERE p.user_id = ?
            ';
            $params = [$userId];
            if ($status !== 'all') {
                $sql .= ' AND p.status = ?';
                $params[] = $status;
            }
            if ($pType !== 'all') {
                $sql .= ' AND p.project_type = ?';
                $params[] = $pType;
            }
            if ($pScope !== 'all') {
                $sql .= ' AND p.project_scope = ?';
                $params[] = $pScope;
            }
            $sql .= ' ORDER BY COALESCE(p.last_worked_on, p.updated_at) DESC LIMIT 100';

            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            return ['projects' => $stmt->fetchAll()];
        }

        case 'get_project': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('SELECT * FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$id, $userId]);
            $project = $stmt->fetch();
            if (!$project) throw new InvalidArgumentException('Project not found.');

            $mStmt = $db->prepare('SELECT * FROM milestones WHERE project_id = ? ORDER BY created_at ASC');
            $mStmt->execute([$id]);
            $milestones = $mStmt->fetchAll();
            foreach ($milestones as &$m) {
                $tStmt = $db->prepare('SELECT * FROM tasks WHERE milestone_id = ? ORDER BY created_at ASC');
                $tStmt->execute([$m['id']]);
                $m['tasks'] = $tStmt->fetchAll();
            }
            unset($m);

            $pStmt = $db->prepare('SELECT * FROM project_parts WHERE project_id = ? ORDER BY created_at ASC');
            $pStmt->execute([$id]);

            $sStmt = $db->prepare('SELECT * FROM project_sessions WHERE project_id = ? ORDER BY created_at DESC LIMIT 15');
            $sStmt->execute([$id]);

            $cStmt = $db->prepare('SELECT id, name, role, context, phone_or_handle, last_contacted FROM contacts WHERE user_id = ? AND project_id = ? ORDER BY name ASC');
            $cStmt->execute([$userId, $id]);

            $lStmt = $db->prepare('SELECT id, type, amount_inr, category, title, status, entry_date FROM ledger_entries WHERE user_id = ? AND project_id = ? ORDER BY entry_date DESC');
            $lStmt->execute([$userId, $id]);

            $vStmt = $db->prepare('SELECT id, title, type, tags, updated_at FROM vault_snippets WHERE user_id = ? AND project_id = ? ORDER BY updated_at DESC');
            $vStmt->execute([$userId, $id]);

            return [
                'project' => $project,
                'milestones' => $milestones,
                'parts' => $pStmt->fetchAll(),
                'recent_sessions' => $sStmt->fetchAll(),
                'contacts' => $cStmt->fetchAll(),
                'ledger_entries' => $lStmt->fetchAll(),
                'vault_snippets' => $vStmt->fetchAll(),
            ];
        }

        case 'create_project': {
            $pName = trim((string)($args['name'] ?? ''));
            if ($pName === '') throw new InvalidArgumentException('name is required.');
            $pType = in_array($args['project_type'] ?? '', ['software', 'hardware', 'research', 'other'], true) ? (string)$args['project_type'] : 'software';
            $pScope = in_array($args['project_scope'] ?? '', ['personal', 'freelance', 'company'], true) ? (string)$args['project_scope'] : 'personal';
            $clientName = !empty($args['client_name']) ? trim((string)$args['client_name']) : null;
            $status = in_array($args['status'] ?? '', ['in_progress', 'idea', 'paused', 'completed'], true) ? (string)$args['status'] : 'in_progress';
            $priority = in_array($args['priority'] ?? '', ['low', 'medium', 'high'], true) ? (string)$args['priority'] : 'medium';
            $category = !empty($args['category']) ? trim((string)$args['category']) : null;
            $desc = !empty($args['description']) ? trim((string)$args['description']) : null;
            $nextAction = !empty($args['resume_next_action']) ? trim((string)$args['resume_next_action']) : null;
            $notes = !empty($args['continuity_notes']) ? trim((string)$args['continuity_notes']) : null;

            $id = Database::uuid();
            $db->prepare('INSERT INTO projects (id, user_id, name, project_type, project_scope, client_name, status, priority, category, description, resume_next_action, continuity_notes, last_worked_on) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
               ->execute([$id, $userId, $pName, $pType, $pScope, $clientName, $status, $priority, $category, $desc, $nextAction, $notes, $now]);

            $stmt = $db->prepare('SELECT * FROM projects WHERE id = ?');
            $stmt->execute([$id]);
            return ['created' => $stmt->fetch()];
        }

        case 'update_project': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('SELECT * FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$id, $userId]);
            $existing = $stmt->fetch();
            if (!$existing) throw new InvalidArgumentException('Project not found.');

            $pName = array_key_exists('name', $args) ? trim((string)$args['name']) : $existing['name'];
            if ($pName === '') throw new InvalidArgumentException('name cannot be empty.');
            $pType = in_array($args['project_type'] ?? '', ['software', 'hardware', 'research', 'other'], true) ? (string)$args['project_type'] : ($existing['project_type'] ?? 'software');
            $pScope = in_array($args['project_scope'] ?? '', ['personal', 'freelance', 'company'], true) ? (string)$args['project_scope'] : ($existing['project_scope'] ?? 'personal');
            $clientName = array_key_exists('client_name', $args) ? (trim((string)$args['client_name']) ?: null) : ($existing['client_name'] ?? null);
            $status = in_array($args['status'] ?? '', ['in_progress', 'idea', 'paused', 'completed'], true) ? (string)$args['status'] : $existing['status'];
            $priority = in_array($args['priority'] ?? '', ['low', 'medium', 'high'], true) ? (string)$args['priority'] : $existing['priority'];
            $category = array_key_exists('category', $args) ? (trim((string)$args['category']) ?: null) : $existing['category'];
            $desc = array_key_exists('description', $args) ? (trim((string)$args['description']) ?: null) : $existing['description'];
            $nextAction = array_key_exists('resume_next_action', $args) ? (trim((string)$args['resume_next_action']) ?: null) : $existing['resume_next_action'];
            $notes = array_key_exists('continuity_notes', $args) ? (trim((string)$args['continuity_notes']) ?: null) : $existing['continuity_notes'];

            $db->prepare('UPDATE projects SET name = ?, project_type = ?, project_scope = ?, client_name = ?, status = ?, priority = ?, category = ?, description = ?, resume_next_action = ?, continuity_notes = ?, updated_at = ? WHERE id = ? AND user_id = ?')
               ->execute([$pName, $pType, $pScope, $clientName, $status, $priority, $category, $desc, $nextAction, $notes, $now, $id, $userId]);

            $stmt->execute([$id, $userId]);
            return ['updated' => $stmt->fetch()];
        }

        case 'log_project_session': {
            $projectId = trim((string)($args['project_id'] ?? ''));
            $summary = trim((string)($args['summary'] ?? ''));
            if ($projectId === '' || $summary === '') throw new InvalidArgumentException('project_id and summary are required.');

            $chk = $db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ?');
            $chk->execute([$projectId, $userId]);
            if (!$chk->fetch()) throw new InvalidArgumentException('Project not found.');

            $nextAction = !empty($args['next_action']) ? trim((string)$args['next_action']) : null;
            $nextNotes = !empty($args['next_session_notes']) ? trim((string)$args['next_session_notes']) : null;
            $duration = isset($args['duration_minutes']) ? (int)$args['duration_minutes'] : null;

            $sid = Database::uuid();
            $db->prepare('INSERT INTO project_sessions (id, project_id, user_id, summary, next_action, next_session_notes, duration_minutes) VALUES (?, ?, ?, ?, ?, ?, ?)')
               ->execute([$sid, $projectId, $userId, $summary, $nextAction, $nextNotes, $duration]);

            $db->prepare('UPDATE projects SET last_worked_on = ?, resume_next_action = COALESCE(?, resume_next_action), updated_at = ? WHERE id = ? AND user_id = ?')
               ->execute([$now, $nextAction, $now, $projectId, $userId]);

            return ['logged_session_id' => $sid, 'project_id' => $projectId];
        }

        case 'add_project_part': {
            $projectId = trim((string)($args['project_id'] ?? ''));
            $partName = trim((string)($args['name'] ?? ''));
            if ($projectId === '' || $partName === '') throw new InvalidArgumentException('project_id and name are required.');

            $chk = $db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ?');
            $chk->execute([$projectId, $userId]);
            if (!$chk->fetch()) throw new InvalidArgumentException('Project not found.');

            $qty = max(1, (int)($args['quantity'] ?? 1));
            $status = in_array($args['status'] ?? '', ['needed', 'ordered', 'collected'], true) ? (string)$args['status'] : 'needed';
            $price = !empty($args['price']) ? trim((string)$args['price']) : null;
            $url = !empty($args['url']) ? trim((string)$args['url']) : null;
            $notes = !empty($args['notes']) ? trim((string)$args['notes']) : null;

            $partId = Database::uuid();
            $db->prepare('INSERT INTO project_parts (id, project_id, name, quantity, status, price, url, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
               ->execute([$partId, $projectId, $partName, $qty, $status, $price, $url, $notes]);

            $stmt = $db->prepare('SELECT * FROM project_parts WHERE id = ?');
            $stmt->execute([$partId]);
            return ['created' => $stmt->fetch()];
        }

        case 'update_project_part': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('SELECT pp.* FROM project_parts pp INNER JOIN projects p ON pp.project_id = p.id WHERE pp.id = ? AND p.user_id = ? LIMIT 1');
            $stmt->execute([$id, $userId]);
            $existing = $stmt->fetch();
            if (!$existing) throw new InvalidArgumentException('Project part not found.');

            $partName = array_key_exists('name', $args) ? trim((string)$args['name']) : $existing['name'];
            if ($partName === '') throw new InvalidArgumentException('name cannot be empty.');
            $qty = array_key_exists('quantity', $args) ? max(1, (int)$args['quantity']) : (int)$existing['quantity'];
            $status = in_array($args['status'] ?? '', ['needed', 'ordered', 'collected'], true) ? (string)$args['status'] : $existing['status'];
            $price = array_key_exists('price', $args) ? (trim((string)$args['price']) ?: null) : $existing['price'];
            $url = array_key_exists('url', $args) ? (trim((string)$args['url']) ?: null) : $existing['url'];
            $notes = array_key_exists('notes', $args) ? (trim((string)$args['notes']) ?: null) : $existing['notes'];

            $db->prepare('UPDATE project_parts SET name = ?, quantity = ?, status = ?, price = ?, url = ?, notes = ? WHERE id = ?')
               ->execute([$partName, $qty, $status, $price, $url, $notes, $id]);

            $stmt->execute([$id, $userId]);
            return ['updated' => $stmt->fetch()];
        }

        case 'add_milestone': {
            $projectId = trim((string)($args['project_id'] ?? ''));
            $title = trim((string)($args['title'] ?? ''));
            if ($projectId === '' || $title === '') throw new InvalidArgumentException('project_id and title are required.');
            $chk = $db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ?');
            $chk->execute([$projectId, $userId]);
            if (!$chk->fetch()) throw new InvalidArgumentException('Project not found.');

            $mid = Database::uuid();
            $desc = !empty($args['description']) ? trim((string)$args['description']) : null;
            $tDate = !empty($args['target_date']) ? (string)$args['target_date'] : null;

            $isSqlite = strtolower((string)$db->getAttribute(PDO::ATTR_DRIVER_NAME)) === 'sqlite';
            $sql = $isSqlite
                ? 'INSERT INTO milestones (id, project_id, title, description, target_date, status, sort_order) VALUES (?, ?, ?, ?, ?, "pending", 0)'
                : 'INSERT INTO milestones (id, project_id, title, description, target_date, status, order_index) VALUES (?, ?, ?, ?, ?, "pending", 0)';
            $db->prepare($sql)->execute([$mid, $projectId, $title, $desc, $tDate]);

            $stmt = $db->prepare('SELECT * FROM milestones WHERE id = ?');
            $stmt->execute([$mid]);
            return ['created' => $stmt->fetch()];
        }

        case 'list_goals': {
            $horizon = (string)($args['horizon'] ?? 'all');
            $status = (string)($args['status'] ?? 'active');

            $sql = 'SELECT g.*, p.name as project_name FROM goals g LEFT JOIN projects p ON g.project_id = p.id WHERE g.user_id = ?';
            $params = [$userId];
            if ($horizon === 'short' || $horizon === 'long') {
                $sql .= ' AND g.horizon = ?';
                $params[] = $horizon;
            }
            if ($status !== 'all') {
                $sql .= ' AND g.status = ?';
                $params[] = $status;
            }
            $sql .= ' ORDER BY CASE WHEN g.horizon = "short" THEN 0 ELSE 1 END, g.updated_at DESC';

            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $goals = $stmt->fetchAll();
            foreach ($goals as &$g) {
                $iStmt = $db->prepare('SELECT * FROM goal_items WHERE goal_id = ? ORDER BY completed ASC, created_at ASC');
                $iStmt->execute([$g['id']]);
                $g['items'] = $iStmt->fetchAll();
            }
            unset($g);

            return ['goals' => $goals];
        }

        case 'create_goal': {
            $title = trim((string)($args['title'] ?? ''));
            if ($title === '') throw new InvalidArgumentException('title is required.');
            $horizon = ($args['horizon'] ?? 'short') === 'long' ? 'long' : 'short';
            $category = in_array($args['category'] ?? '', ['health', 'hardware', 'career', 'finance', 'learning', 'personal', 'general'], true) ? (string)$args['category'] : 'general';
            $startVal = isset($args['start_value']) ? (float)$args['start_value'] : null;
            $currVal = isset($args['current_value']) ? (float)$args['current_value'] : $startVal;
            $targetVal = isset($args['target_value']) ? (float)$args['target_value'] : null;
            $unit = !empty($args['unit']) ? trim((string)$args['unit']) : null;
            $tDate = !empty($args['target_date']) ? (string)$args['target_date'] : null;
            $desc = !empty($args['description']) ? trim((string)$args['description']) : null;
            $projectId = !empty($args['project_id']) ? (string)$args['project_id'] : null;

            $id = Database::uuid();
            $db->prepare('INSERT INTO goals (id, user_id, project_id, title, description, horizon, category, status, start_value, current_value, target_value, unit, target_date) VALUES (?, ?, ?, ?, ?, ?, ?, "active", ?, ?, ?, ?, ?)')
               ->execute([$id, $userId, $projectId, $title, $desc, $horizon, $category, $startVal, $currVal, $targetVal, $unit, $tDate]);

            $stmt = $db->prepare('SELECT * FROM goals WHERE id = ?');
            $stmt->execute([$id]);
            return ['created' => $stmt->fetch()];
        }

        case 'update_goal': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('SELECT * FROM goals WHERE id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$id, $userId]);
            $existing = $stmt->fetch();
            if (!$existing) throw new InvalidArgumentException('Goal not found.');

            $title = array_key_exists('title', $args) ? trim((string)$args['title']) : $existing['title'];
            if ($title === '') throw new InvalidArgumentException('title cannot be empty.');
            $horizon = array_key_exists('horizon', $args) ? (($args['horizon'] === 'long') ? 'long' : 'short') : $existing['horizon'];
            $currVal = array_key_exists('current_value', $args) ? ($args['current_value'] !== null ? (float)$args['current_value'] : null) : $existing['current_value'];
            $targetVal = array_key_exists('target_value', $args) ? ($args['target_value'] !== null ? (float)$args['target_value'] : null) : $existing['target_value'];
            $unit = array_key_exists('unit', $args) ? (trim((string)$args['unit']) ?: null) : $existing['unit'];
            $tDate = array_key_exists('target_date', $args) ? ((string)$args['target_date'] ?: null) : $existing['target_date'];
            $desc = array_key_exists('description', $args) ? (trim((string)$args['description']) ?: null) : $existing['description'];
            $status = in_array($args['status'] ?? '', ['active', 'achieved', 'paused'], true) ? (string)$args['status'] : $existing['status'];

            if (!array_key_exists('status', $args) && $targetVal !== null && $currVal !== null) {
                $start = $existing['start_value'] !== null ? (float)$existing['start_value'] : 0.0;
                if (($targetVal >= $start && $currVal >= $targetVal) || ($targetVal < $start && $currVal <= $targetVal)) {
                    $status = 'achieved';
                }
            }

            $db->prepare('UPDATE goals SET title = ?, horizon = ?, status = ?, current_value = ?, target_value = ?, unit = ?, target_date = ?, description = ?, updated_at = ? WHERE id = ? AND user_id = ?')
               ->execute([$title, $horizon, $status, $currVal, $targetVal, $unit, $tDate, $desc, $now, $id, $userId]);

            $stmt->execute([$id, $userId]);
            return ['updated' => $stmt->fetch()];
        }

        case 'add_goal_item': {
            $goalId = trim((string)($args['goal_id'] ?? ''));
            $title = trim((string)($args['title'] ?? ''));
            if ($goalId === '' || $title === '') throw new InvalidArgumentException('goal_id and title are required.');
            $chk = $db->prepare('SELECT id FROM goals WHERE id = ? AND user_id = ?');
            $chk->execute([$goalId, $userId]);
            if (!$chk->fetch()) throw new InvalidArgumentException('Goal not found.');

            $itemType = ($args['item_type'] ?? 'step') === 'part' ? 'part' : 'step';
            $qty = max(1, (int)($args['quantity'] ?? 1));
            $giId = Database::uuid();
            $db->prepare('INSERT INTO goal_items (id, goal_id, title, item_type, quantity, completed) VALUES (?, ?, ?, ?, ?, 0)')
               ->execute([$giId, $goalId, $title, $itemType, $qty]);

            $stmt = $db->prepare('SELECT * FROM goal_items WHERE id = ?');
            $stmt->execute([$giId]);
            return ['created' => $stmt->fetch()];
        }

        case 'toggle_goal_item': {
            $id = trim((string)($args['id'] ?? ''));
            $completed = !empty($args['completed']) ? 1 : 0;
            $db->prepare('UPDATE goal_items SET completed = ? WHERE id = ? AND goal_id IN (SELECT id FROM goals WHERE user_id = ?)')
               ->execute([$completed, $id, $userId]);

            $stmt = $db->prepare('SELECT * FROM goal_items WHERE id = ?');
            $stmt->execute([$id]);
            return ['updated' => $stmt->fetch()];
        }

        case 'list_ideas': {
            $cat = (string)($args['category'] ?? 'all');
            $stage = (string)($args['stage'] ?? 'all');
            $sql = 'SELECT * FROM ideas WHERE user_id = ?';
            $params = [$userId];
            if ($cat !== 'all') {
                $sql .= ' AND category = ?';
                $params[] = $cat;
            }
            if ($stage !== 'all') {
                $sql .= ' AND stage = ?';
                $params[] = $stage;
            }
            $sql .= ' ORDER BY is_pinned DESC, updated_at DESC LIMIT 100';

            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            return ['ideas' => $stmt->fetchAll()];
        }

        case 'create_idea': {
            $title = trim((string)($args['title'] ?? ''));
            if ($title === '') throw new InvalidArgumentException('title is required.');
            $content = !empty($args['content']) ? trim((string)$args['content']) : null;
            $cat = in_array($args['category'] ?? '', ['app', 'hardware', 'content', 'business', 'life', 'general'], true) ? (string)$args['category'] : 'general';
            $stage = in_array($args['stage'] ?? '', ['spark', 'exploring', 'ready'], true) ? (string)$args['stage'] : 'spark';
            $pinned = !empty($args['is_pinned']) ? 1 : 0;

            $id = Database::uuid();
            $db->prepare('INSERT INTO ideas (id, user_id, title, content, category, stage, is_pinned) VALUES (?, ?, ?, ?, ?, ?, ?)')
               ->execute([$id, $userId, $title, $content, $cat, $stage, $pinned]);

            $stmt = $db->prepare('SELECT * FROM ideas WHERE id = ?');
            $stmt->execute([$id]);
            return ['created' => $stmt->fetch()];
        }

        case 'update_idea': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('SELECT * FROM ideas WHERE id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$id, $userId]);
            $existing = $stmt->fetch();
            if (!$existing) throw new InvalidArgumentException('Idea not found.');

            $title = array_key_exists('title', $args) ? trim((string)$args['title']) : $existing['title'];
            if ($title === '') throw new InvalidArgumentException('title cannot be empty.');
            $content = array_key_exists('content', $args) ? (trim((string)$args['content']) ?: null) : $existing['content'];
            $cat = in_array($args['category'] ?? '', ['app', 'hardware', 'content', 'business', 'life', 'general'], true) ? (string)$args['category'] : $existing['category'];
            $stage = in_array($args['stage'] ?? '', ['spark', 'exploring', 'ready'], true) ? (string)$args['stage'] : $existing['stage'];
            $pinned = array_key_exists('is_pinned', $args) ? (!empty($args['is_pinned']) ? 1 : 0) : (int)$existing['is_pinned'];

            $db->prepare('UPDATE ideas SET title = ?, content = ?, category = ?, stage = ?, is_pinned = ?, updated_at = ? WHERE id = ? AND user_id = ?')
               ->execute([$title, $content, $cat, $stage, $pinned, $now, $id, $userId]);

            $stmt->execute([$id, $userId]);
            return ['updated' => $stmt->fetch()];
        }

        case 'promote_idea': {
            $id = trim((string)($args['id'] ?? ''));
            $target = (string)($args['target'] ?? 'todo');
            $stmt = $db->prepare('SELECT * FROM ideas WHERE id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$id, $userId]);
            $idea = $stmt->fetch();
            if (!$idea) throw new InvalidArgumentException('Idea not found.');

            $newId = Database::uuid();
            if ($target === 'project') {
                $pType = $idea['category'] === 'hardware' ? 'hardware' : 'software';
                $db->prepare('INSERT INTO projects (id, user_id, name, description, priority, category, project_type, status) VALUES (?, ?, ?, ?, "medium", ?, ?, "in_progress")')
                   ->execute([$newId, $userId, $idea['title'], $idea['content'], ucfirst($idea['category']), $pType]);
                return ['promoted_to' => 'project', 'id' => $newId, 'project_type' => $pType];
            } elseif ($target === 'goal') {
                $catMap = ['hardware' => 'hardware', 'life' => 'personal', 'business' => 'career'];
                $gCat = $catMap[$idea['category']] ?? 'general';
                $db->prepare('INSERT INTO goals (id, user_id, title, description, horizon, category, status) VALUES (?, ?, ?, ?, "short", ?, "active")')
                   ->execute([$newId, $userId, $idea['title'], $idea['content'], $gCat]);
                return ['promoted_to' => 'goal', 'id' => $newId];
            } else {
                $db->prepare('INSERT INTO todos (id, user_id, title, notes, target_date, priority, completed) VALUES (?, ?, ?, ?, ?, "medium", 0)')
                   ->execute([$newId, $userId, $idea['title'], $idea['content'], $today]);
                return ['promoted_to' => 'todo', 'id' => $newId, 'target_date' => $today];
            }
        }

        case 'list_readings': {
            $status = (string)($args['status'] ?? 'all');
            $sql = 'SELECT * FROM reading_items WHERE user_id = ?';
            $params = [$userId];
            if ($status !== 'all') {
                $sql .= ' AND status = ?';
                $params[] = $status;
            }
            $sql .= ' ORDER BY updated_at DESC LIMIT 100';
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            return ['readings' => $stmt->fetchAll()];
        }

        case 'add_reading': {
            $title = trim((string)($args['title'] ?? ''));
            if ($title === '') throw new InvalidArgumentException('title is required.');
            $author = !empty($args['author']) ? trim((string)$args['author']) : null;
            $format = in_array($args['format'] ?? '', ['book', 'ebook', 'article', 'paper'], true) ? (string)$args['format'] : 'book';
            $status = in_array($args['status'] ?? '', ['reading', 'to_read', 'completed'], true) ? (string)$args['status'] : 'reading';
            $totPages = isset($args['total_pages']) ? max(1, (int)$args['total_pages']) : null;
            $currPage = max(0, (int)($args['current_page'] ?? 0));
            $goal = !empty($args['next_reading_goal']) ? trim((string)$args['next_reading_goal']) : null;

            $id = Database::uuid();
            $db->prepare('INSERT INTO reading_items (id, user_id, title, author, format, status, total_pages, current_page, next_reading_goal) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
               ->execute([$id, $userId, $title, $author, $format, $status, $totPages, $currPage, $goal]);

            $stmt = $db->prepare('SELECT * FROM reading_items WHERE id = ?');
            $stmt->execute([$id]);
            return ['created' => $stmt->fetch()];
        }

        case 'update_reading': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('SELECT * FROM reading_items WHERE id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$id, $userId]);
            $existing = $stmt->fetch();
            if (!$existing) throw new InvalidArgumentException('Reading item not found.');

            $currPage = array_key_exists('current_page', $args) ? max(0, (int)$args['current_page']) : (int)$existing['current_page'];
            $totPages = array_key_exists('total_pages', $args) ? ($args['total_pages'] !== null ? max(1, (int)$args['total_pages']) : null) : $existing['total_pages'];
            $status = in_array($args['status'] ?? '', ['reading', 'to_read', 'completed'], true) ? (string)$args['status'] : $existing['status'];
            $goal = array_key_exists('next_reading_goal', $args) ? (trim((string)$args['next_reading_goal']) ?: null) : $existing['next_reading_goal'];

            if (!array_key_exists('status', $args) && $totPages !== null && $currPage >= $totPages) {
                $status = 'completed';
            }

            $db->prepare('UPDATE reading_items SET current_page = ?, total_pages = ?, status = ?, next_reading_goal = ?, updated_at = ? WHERE id = ? AND user_id = ?')
               ->execute([$currPage, $totPages, $status, $goal, $now, $id, $userId]);

            $stmt->execute([$id, $userId]);
            return ['updated' => $stmt->fetch()];
        }

        case 'list_learning': {
            $status = (string)($args['status'] ?? 'all');
            $sql = 'SELECT * FROM learning_items WHERE user_id = ?';
            $params = [$userId];
            if ($status !== 'all') {
                $sql .= ' AND status = ?';
                $params[] = $status;
            }
            $sql .= ' ORDER BY updated_at DESC LIMIT 50';
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $items = $stmt->fetchAll();

            foreach ($items as &$item) {
                $item = mcpHydrateLearningRoadmap($db, $item);
            }
            unset($item);

            return ['learning_items' => $items];
        }

        case 'get_learning_roadmap': {
            $id = trim((string)($args['id'] ?? ''));
            if ($id === '') throw new InvalidArgumentException('id is required.');
            $stmt = $db->prepare('SELECT * FROM learning_items WHERE id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$id, $userId]);
            $item = $stmt->fetch();
            if (!$item) throw new InvalidArgumentException('Learning roadmap not found.');

            return ['roadmap' => mcpHydrateLearningRoadmap($db, $item)];
        }

        case 'create_learning_roadmap': {
            $title = trim((string)($args['title'] ?? ''));
            if ($title === '') throw new InvalidArgumentException('title is required.');
            $category = !empty($args['category']) ? trim((string)$args['category']) : null;
            $description = !empty($args['description']) ? trim((string)$args['description']) : null;
            $status = in_array($args['status'] ?? '', ['not_started', 'in_progress', 'completed', 'paused', 'archived'], true) ? (string)$args['status'] : 'in_progress';

            $rawTopics = $args['topics'] ?? $args['steps'] ?? $args['modules'] ?? null;
            $normalizedTopics = mcpNormalizeTopicList($args['topics'] ?? null, $args['modules'] ?? $args['steps'] ?? null);
            $hasRawTopics = ($rawTopics !== null && $rawTopics !== '' && $rawTopics !== []);
            if ($hasRawTopics && empty($normalizedTopics)) {
                throw new InvalidArgumentException('topics payload was provided but contained no valid topic objects with a title.');
            }

            $lid = Database::uuid();
            mcpRunInTransaction($db, function () use ($db, $lid, $userId, $title, $description, $category, $status, $normalizedTopics, $now): void {
                $db->prepare('INSERT INTO learning_items (id, user_id, title, description, category, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                   ->execute([$lid, $userId, $title, $description, $category, $status, $now, $now]);

                $stepIdx = 1;
                foreach ($normalizedTopics as $tInput) {
                    $orderIndex = isset($tInput['order_index']) ? (int)$tInput['order_index'] : $stepIdx;
                    mcpInsertLearningTopic($db, $lid, $tInput, $orderIndex, $now);
                    $stepIdx = max($stepIdx + 1, $orderIndex + 1);
                }
            });

            $stmt = $db->prepare('SELECT * FROM learning_items WHERE id = ?');
            $stmt->execute([$lid]);
            $hydrated = mcpHydrateLearningRoadmap($db, $stmt->fetch());
            return [
                'created' => $hydrated,
                'id' => $hydrated['id'],
                'total_topics' => $hydrated['progress']['total_topics'],
                'total_resources' => $hydrated['progress']['total_resources'],
            ];
        }

        case 'update_learning_roadmap': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('SELECT * FROM learning_items WHERE id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$id, $userId]);
            $existing = $stmt->fetch();
            if (!$existing) throw new InvalidArgumentException('Learning roadmap not found.');

            $title = array_key_exists('title', $args) ? trim((string)$args['title']) : $existing['title'];
            if ($title === '') throw new InvalidArgumentException('title cannot be empty.');
            $description = array_key_exists('description', $args) ? (trim((string)$args['description']) ?: null) : $existing['description'];
            $category = array_key_exists('category', $args) ? (trim((string)$args['category']) ?: null) : $existing['category'];
            $status = in_array($args['status'] ?? '', ['not_started', 'in_progress', 'completed', 'paused', 'archived'], true) ? (string)$args['status'] : $existing['status'];

            $db->prepare('UPDATE learning_items SET title = ?, description = ?, category = ?, status = ?, updated_at = ? WHERE id = ? AND user_id = ?')
               ->execute([$title, $description, $category, $status, $now, $id, $userId]);

            $stmt->execute([$id, $userId]);
            return ['updated' => mcpHydrateLearningRoadmap($db, $stmt->fetch())];
        }

        case 'delete_learning_roadmap': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('SELECT id FROM learning_items WHERE id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$id, $userId]);
            if (!$stmt->fetch()) throw new InvalidArgumentException('Learning roadmap not found.');

            $db->prepare('DELETE FROM learning_items WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
            return ['deleted' => true, 'id' => $id];
        }

        case 'add_learning_topic': {
            $learningId = trim((string)($args['learning_id'] ?? ''));
            $chk = $db->prepare('SELECT id FROM learning_items WHERE id = ? AND user_id = ? LIMIT 1');
            $chk->execute([$learningId, $userId]);
            if (!$chk->fetch()) throw new InvalidArgumentException('Learning roadmap not found.');

            // Also tolerate batch payload if caller passes `topics` to add_learning_topic
            if (isset($args['topics']) && empty(trim((string)($args['title'] ?? '')))) {
                return executeMcpTool($db, $user, 'add_learning_topics', $args);
            }

            $title = trim((string)($args['title'] ?? $args['name'] ?? ''));
            if ($title === '') throw new InvalidArgumentException('title is required.');
            $phase = !empty($args['phase']) ? trim((string)$args['phase']) : null;
            $allowDuplicate = !empty($args['allow_duplicate']);

            if (!$allowDuplicate) {
                $dup = mcpFindExistingTopicByTitlePhase($db, $learningId, $title, $phase);
                if ($dup) {
                    $rStmt = $db->prepare('SELECT * FROM learning_resources WHERE topic_id = ? ORDER BY order_index ASC, created_at ASC');
                    $rStmt->execute([$dup['id']]);
                    $dup['resources'] = $rStmt->fetchAll();
                    return ['created' => $dup, 'deduplicated' => true];
                }
            }

            $tid = mcpRunInTransaction($db, function () use ($db, $learningId, $args, $title, $now): string {
                $topicInput = $args;
                $topicInput['title'] = $title;
                if (array_key_exists('order_index', $args)) {
                    $orderIndex = (int)$args['order_index'];
                } else {
                    $mStmt = $db->prepare('SELECT COALESCE(MAX(order_index), 0) FROM learning_topics WHERE learning_id = ?');
                    $mStmt->execute([$learningId]);
                    $orderIndex = ((int)$mStmt->fetchColumn()) + 1;
                }
                $newTid = mcpInsertLearningTopic($db, $learningId, $topicInput, $orderIndex, $now);
                $db->prepare('UPDATE learning_items SET updated_at = ? WHERE id = ?')->execute([$now, $learningId]);
                return $newTid;
            });

            $tStmt = $db->prepare('SELECT * FROM learning_topics WHERE id = ?');
            $tStmt->execute([$tid]);
            $topic = $tStmt->fetch();
            $rStmt = $db->prepare('SELECT * FROM learning_resources WHERE topic_id = ? ORDER BY order_index ASC, created_at ASC');
            $rStmt->execute([$tid]);
            $topic['resources'] = $rStmt->fetchAll();

            return ['created' => $topic];
        }

        case 'add_learning_topics': {
            $learningId = trim((string)($args['learning_id'] ?? ''));
            $chk = $db->prepare('SELECT * FROM learning_items WHERE id = ? AND user_id = ? LIMIT 1');
            $chk->execute([$learningId, $userId]);
            $roadmapRow = $chk->fetch();
            if (!$roadmapRow) throw new InvalidArgumentException('Learning roadmap not found.');

            $normalizedTopics = mcpNormalizeTopicList($args['topics'] ?? null, $args['modules'] ?? $args['steps'] ?? null);
            if (empty($normalizedTopics)) {
                throw new InvalidArgumentException('topics array must contain at least one valid topic with a title.');
            }

            $replaceExisting = !empty($args['replace_existing']);
            $skipDuplicates = !array_key_exists('skip_duplicates', $args) || !empty($args['skip_duplicates']);

            $counts = mcpRunInTransaction($db, function () use ($db, $learningId, $normalizedTopics, $replaceExisting, $skipDuplicates, $now): array {
                if ($replaceExisting) {
                    $db->prepare('DELETE FROM learning_topics WHERE learning_id = ?')->execute([$learningId]);
                    $nextOrder = 1;
                } else {
                    $mStmt = $db->prepare('SELECT COALESCE(MAX(order_index), 0) FROM learning_topics WHERE learning_id = ?');
                    $mStmt->execute([$learningId]);
                    $nextOrder = ((int)$mStmt->fetchColumn()) + 1;
                }

                $added = 0;
                $skipped = 0;
                foreach ($normalizedTopics as $tInput) {
                    $tTitle = (string)$tInput['title'];
                    $tPhase = !empty($tInput['phase']) ? trim((string)$tInput['phase']) : null;
                    if (!$replaceExisting && $skipDuplicates && mcpFindExistingTopicByTitlePhase($db, $learningId, $tTitle, $tPhase)) {
                        $skipped++;
                        continue;
                    }
                    $orderIndex = isset($tInput['order_index']) ? (int)$tInput['order_index'] : $nextOrder;
                    mcpInsertLearningTopic($db, $learningId, $tInput, $orderIndex, $now);
                    $nextOrder = max($nextOrder + 1, $orderIndex + 1);
                    $added++;
                }

                $db->prepare('UPDATE learning_items SET updated_at = ? WHERE id = ?')->execute([$now, $learningId]);
                return ['added' => $added, 'skipped' => $skipped];
            });

            $chk->execute([$learningId, $userId]);
            $hydrated = mcpHydrateLearningRoadmap($db, $chk->fetch());
            return [
                'roadmap' => $hydrated,
                'added_count' => $counts['added'],
                'skipped_count' => $counts['skipped'],
                'total_topics' => $hydrated['progress']['total_topics'],
            ];
        }

        case 'update_learning_topic': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('SELECT lt.* FROM learning_topics lt INNER JOIN learning_items li ON lt.learning_id = li.id WHERE lt.id = ? AND li.user_id = ? LIMIT 1');
            $stmt->execute([$id, $userId]);
            $existing = $stmt->fetch();
            if (!$existing) throw new InvalidArgumentException('Learning topic not found.');

            $title = array_key_exists('title', $args) ? trim((string)$args['title']) : $existing['title'];
            if ($title === '') throw new InvalidArgumentException('title cannot be empty.');
            $phase = array_key_exists('phase', $args) ? (trim((string)$args['phase']) ?: null) : ($existing['phase'] ?? null);
            $description = array_key_exists('description', $args) ? (trim((string)$args['description']) ?: null) : $existing['description'];
            $keyConcepts = array_key_exists('key_concepts', $args) ? mcpNormalizeKeyConcepts($args['key_concepts']) : ($existing['key_concepts'] ?? null);
            $estimatedTime = array_key_exists('estimated_time', $args) ? (trim((string)$args['estimated_time']) ?: null) : ($existing['estimated_time'] ?? null);
            $isMilestone = array_key_exists('is_milestone', $args) ? (!empty($args['is_milestone']) ? 1 : 0) : (int)($existing['is_milestone'] ?? 0);
            $orderIndex = array_key_exists('order_index', $args) ? (int)$args['order_index'] : (int)($existing['order_index'] ?? 0);
            $completed = array_key_exists('completed', $args) ? (!empty($args['completed']) ? 1 : 0) : (int)$existing['completed'];
            $completedAt = $completed ? ($existing['completed_at'] ?: $now) : null;

            $db->prepare('UPDATE learning_topics SET phase = ?, title = ?, description = ?, key_concepts = ?, estimated_time = ?, is_milestone = ?, order_index = ?, completed = ?, completed_at = ?, updated_at = ? WHERE id = ?')
               ->execute([$phase, $title, $description, $keyConcepts, $estimatedTime, $isMilestone, $orderIndex, $completed, $completedAt, $now, $id]);
            $db->prepare('UPDATE learning_items SET updated_at = ? WHERE id = ?')->execute([$now, $existing['learning_id']]);

            $stmt->execute([$id, $userId]);
            return ['updated' => $stmt->fetch()];
        }

        case 'delete_learning_topic': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('SELECT lt.id, lt.learning_id FROM learning_topics lt INNER JOIN learning_items li ON lt.learning_id = li.id WHERE lt.id = ? AND li.user_id = ? LIMIT 1');
            $stmt->execute([$id, $userId]);
            $existing = $stmt->fetch();
            if (!$existing) throw new InvalidArgumentException('Learning topic not found.');

            $db->prepare('DELETE FROM learning_topics WHERE id = ?')->execute([$id]);
            $db->prepare('UPDATE learning_items SET updated_at = ? WHERE id = ?')->execute([$now, $existing['learning_id']]);
            return ['deleted' => true, 'id' => $id];
        }

        case 'add_learning_resource': {
            $topicId = trim((string)($args['topic_id'] ?? ''));
            $chk = $db->prepare('SELECT lt.id, lt.learning_id FROM learning_topics lt INNER JOIN learning_items li ON lt.learning_id = li.id WHERE lt.id = ? AND li.user_id = ? LIMIT 1');
            $chk->execute([$topicId, $userId]);
            $topicRow = $chk->fetch();
            if (!$topicRow) throw new InvalidArgumentException('Learning topic not found.');

            $title = trim((string)($args['title'] ?? ''));
            if ($title === '') throw new InvalidArgumentException('title is required.');
            $allowedTypes = ['video', 'article', 'book', 'course', 'documentation', 'project'];
            $type = in_array($args['type'] ?? '', $allowedTypes, true) ? (string)$args['type'] : 'video';
            $url = !empty($args['url']) ? trim((string)$args['url']) : null;

            if (array_key_exists('order_index', $args)) {
                $orderIndex = (int)$args['order_index'];
            } else {
                $mStmt = $db->prepare('SELECT COALESCE(MAX(order_index), 0) FROM learning_resources WHERE topic_id = ?');
                $mStmt->execute([$topicId]);
                $orderIndex = ((int)$mStmt->fetchColumn()) + 1;
            }

            $rid = Database::uuid();
            $db->prepare('INSERT INTO learning_resources (id, topic_id, title, type, url, completed, last_timestamp_seconds, order_index, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 0, 0, ?, ?, ?)')
               ->execute([$rid, $topicId, $title, $type, $url, $orderIndex, $now, $now]);
            $db->prepare('UPDATE learning_items SET updated_at = ? WHERE id = ?')->execute([$now, $topicRow['learning_id']]);

            $rStmt = $db->prepare('SELECT * FROM learning_resources WHERE id = ?');
            $rStmt->execute([$rid]);
            return ['created' => $rStmt->fetch()];
        }

        case 'update_learning_resource': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('SELECT lr.*, lt.learning_id FROM learning_resources lr INNER JOIN learning_topics lt ON lr.topic_id = lt.id INNER JOIN learning_items li ON lt.learning_id = li.id WHERE lr.id = ? AND li.user_id = ? LIMIT 1');
            $stmt->execute([$id, $userId]);
            $existing = $stmt->fetch();
            if (!$existing) throw new InvalidArgumentException('Learning resource not found.');

            $title = array_key_exists('title', $args) ? trim((string)$args['title']) : $existing['title'];
            if ($title === '') throw new InvalidArgumentException('title cannot be empty.');
            $allowedTypes = ['video', 'article', 'book', 'course', 'documentation', 'project'];
            $type = in_array($args['type'] ?? '', $allowedTypes, true) ? (string)$args['type'] : $existing['type'];
            $url = array_key_exists('url', $args) ? (trim((string)$args['url']) ?: null) : $existing['url'];
            $completed = array_key_exists('completed', $args) ? (!empty($args['completed']) ? 1 : 0) : (int)$existing['completed'];
            $ts = array_key_exists('last_timestamp_seconds', $args) ? max(0, (int)$args['last_timestamp_seconds']) : (int)$existing['last_timestamp_seconds'];
            $orderIndex = array_key_exists('order_index', $args) ? (int)$args['order_index'] : (int)($existing['order_index'] ?? 0);

            $db->prepare('UPDATE learning_resources SET title = ?, type = ?, url = ?, completed = ?, last_timestamp_seconds = ?, order_index = ?, updated_at = ? WHERE id = ?')
               ->execute([$title, $type, $url, $completed, $ts, $orderIndex, $now, $id]);
            $db->prepare('UPDATE learning_items SET updated_at = ? WHERE id = ?')->execute([$now, $existing['learning_id']]);

            $stmt->execute([$id, $userId]);
            return ['updated' => $stmt->fetch()];
        }

        case 'delete_learning_resource': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('SELECT lr.id, lt.learning_id FROM learning_resources lr INNER JOIN learning_topics lt ON lr.topic_id = lt.id INNER JOIN learning_items li ON lt.learning_id = li.id WHERE lr.id = ? AND li.user_id = ? LIMIT 1');
            $stmt->execute([$id, $userId]);
            $existing = $stmt->fetch();
            if (!$existing) throw new InvalidArgumentException('Learning resource not found.');

            $db->prepare('DELETE FROM learning_resources WHERE id = ?')->execute([$id]);
            $db->prepare('UPDATE learning_items SET updated_at = ? WHERE id = ?')->execute([$now, $existing['learning_id']]);
            return ['deleted' => true, 'id' => $id];
        }

        case 'list_habits': {
            $targetDate = !empty($args['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$args['date']) ? (string)$args['date'] : $today;
            $hStmt = $db->prepare('SELECT * FROM habits WHERE user_id = ? AND is_active = 1 ORDER BY created_at ASC');
            $hStmt->execute([$userId]);
            $habits = $hStmt->fetchAll();

            $lStmt = $db->prepare('SELECT * FROM habit_logs WHERE user_id = ? ORDER BY log_date DESC LIMIT 200');
            $lStmt->execute([$userId]);
            $allLogs = $lStmt->fetchAll();

            $byHabit = [];
            $recentMisses = [];
            foreach ($allLogs as $l) {
                $byHabit[$l['habit_id']][$l['log_date']] = $l;
                if ($l['status'] === 'missed' && count($recentMisses) < 20) {
                    $recentMisses[] = $l;
                }
            }

            foreach ($habits as &$hb) {
                $hid = $hb['id'];
                $day = $byHabit[$hid][$targetDate] ?? null;
                $hb['date'] = $targetDate;
                $hb['status_on_date'] = $day['status'] ?? null;
                $hb['miss_reason_on_date'] = $day['miss_reason'] ?? null;
            }
            unset($hb);

            return ['date' => $targetDate, 'habits' => $habits, 'recent_misses' => $recentMisses];
        }

        case 'create_habit': {
            $title = trim((string)($args['title'] ?? ''));
            if ($title === '') throw new InvalidArgumentException('title is required.');
            $targetTime = !empty($args['target_time']) ? trim((string)$args['target_time']) : null;
            $cat = in_array($args['category'] ?? '', ['morning', 'health', 'focus', 'learning', 'routine'], true) ? (string)$args['category'] : 'routine';

            $hid = Database::uuid();
            $db->prepare('INSERT INTO habits (id, user_id, title, target_time, category, is_active) VALUES (?, ?, ?, ?, ?, 1)')
               ->execute([$hid, $userId, $title, $targetTime, $cat]);

            $stmt = $db->prepare('SELECT * FROM habits WHERE id = ?');
            $stmt->execute([$hid]);
            return ['created' => $stmt->fetch()];
        }

        case 'log_habit': {
            $habitId = trim((string)($args['habit_id'] ?? ''));
            $logDate = !empty($args['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$args['date']) ? (string)$args['date'] : $today;
            $status = ($args['status'] ?? 'done') === 'missed' ? 'missed' : 'done';
            $missReason = trim((string)($args['miss_reason'] ?? ''));

            $chk = $db->prepare('SELECT id FROM habits WHERE id = ? AND user_id = ? LIMIT 1');
            $chk->execute([$habitId, $userId]);
            if (!$chk->fetch()) throw new InvalidArgumentException('Habit not found.');
            if ($status === 'missed' && $missReason === '') throw new InvalidArgumentException('miss_reason is required when status is missed.');

            $storedReason = $status === 'missed' ? $missReason : null;
            $existing = $db->prepare('SELECT id FROM habit_logs WHERE habit_id = ? AND log_date = ? LIMIT 1');
            $existing->execute([$habitId, $logDate]);
            $eid = $existing->fetchColumn();

            if ($eid) {
                $db->prepare('UPDATE habit_logs SET status = ?, miss_reason = ?, updated_at = ? WHERE id = ?')
                   ->execute([$status, $storedReason, $now, $eid]);
            } else {
                $db->prepare('INSERT INTO habit_logs (id, habit_id, user_id, log_date, status, miss_reason, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                   ->execute([Database::uuid(), $habitId, $userId, $logDate, $status, $storedReason, $now, $now]);
            }

            $stmt = $db->prepare('SELECT * FROM habit_logs WHERE habit_id = ? AND log_date = ? LIMIT 1');
            $stmt->execute([$habitId, $logDate]);
            return ['logged' => $stmt->fetch()];
        }

        case 'list_sleep_logs': {
            $limit = max(1, min(60, (int)($args['limit'] ?? 14)));
            $stmt = $db->prepare("SELECT * FROM sleep_logs WHERE user_id = ? ORDER BY sleep_date DESC LIMIT {$limit}");
            $stmt->execute([$userId]);
            $prefs = !empty($user['preferences']) ? (json_decode((string)$user['preferences'], true) ?: []) : [];
            return [
                'sleep_target' => (string)($prefs['sleep_target'] ?? '22:30'),
                'sleep_logs' => $stmt->fetchAll(),
            ];
        }

        case 'log_sleep_time': {
            $bedtime = trim((string)($args['bedtime'] ?? ''));
            if (!preg_match('/^\d{2}:\d{2}$/', $bedtime)) throw new InvalidArgumentException('bedtime must be HH:MM (24h).');
            $wakeTime = trim((string)($args['wake_time'] ?? ''));
            $validWake = preg_match('/^\d{2}:\d{2}$/', $wakeTime) ? $wakeTime : null;
            $sleepDate = trim((string)($args['sleep_date'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sleepDate)) {
                $sleepDate = ((int)date('G') < 5) ? getYesterdayDate() : $today;
            }
            $note = !empty($args['note']) ? trim((string)$args['note']) : null;

            $chk = $db->prepare('SELECT id, wake_time FROM sleep_logs WHERE user_id = ? AND sleep_date = ? LIMIT 1');
            $chk->execute([$userId, $sleepDate]);
            $existing = $chk->fetch();
            if ($existing) {
                $finalWake = $validWake ?? ($existing['wake_time'] ?: null);
                $db->prepare('UPDATE sleep_logs SET bedtime = ?, wake_time = ?, note = ?, logged_at = ?, updated_at = ? WHERE id = ?')
                   ->execute([$bedtime, $finalWake, $note, $now, $now, $existing['id']]);
            } else {
                $db->prepare('INSERT INTO sleep_logs (id, user_id, sleep_date, bedtime, wake_time, note, logged_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                   ->execute([Database::uuid(), $userId, $sleepDate, $bedtime, $validWake, $note, $now, $now, $now]);
            }
            $stmt = $db->prepare('SELECT * FROM sleep_logs WHERE user_id = ? AND sleep_date = ? LIMIT 1');
            $stmt->execute([$userId, $sleepDate]);
            return ['logged' => $stmt->fetch()];
        }

        case 'log_wakeup_time': {
            $wakeTime = trim((string)($args['wake_time'] ?? ''));
            if (!preg_match('/^\d{2}:\d{2}$/', $wakeTime)) throw new InvalidArgumentException('wake_time must be HH:MM (24h).');
            $sleepDate = trim((string)($args['sleep_date'] ?? ''));

            $row = null;
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $sleepDate)) {
                $s = $db->prepare('SELECT * FROM sleep_logs WHERE user_id = ? AND sleep_date = ? LIMIT 1');
                $s->execute([$userId, $sleepDate]);
                $row = $s->fetch() ?: null;
            }
            if (!$row) {
                $s = $db->prepare('SELECT * FROM sleep_logs WHERE user_id = ? AND wake_time IS NULL ORDER BY sleep_date DESC LIMIT 1');
                $s->execute([$userId]);
                $row = $s->fetch() ?: null;
            }
            if ($row) {
                $db->prepare('UPDATE sleep_logs SET wake_time = ?, updated_at = ? WHERE id = ?')->execute([$wakeTime, $now, $row['id']]);
                $s = $db->prepare('SELECT * FROM sleep_logs WHERE id = ?');
                $s->execute([$row['id']]);
                return ['logged' => $s->fetch()];
            }
            throw new InvalidArgumentException('No matching sleep log found. Log bedtime first with log_sleep_time.');
        }

        // --- CONTACTS ---
        case 'list_contacts': {
            $context = (string)($args['context'] ?? 'all');
            $projectId = trim((string)($args['project_id'] ?? ''));
            $search = trim((string)($args['search'] ?? ''));

            $sql = 'SELECT c.*, p.name as project_name FROM contacts c LEFT JOIN projects p ON c.project_id = p.id WHERE c.user_id = ?';
            $params = [$userId];
            if ($context !== 'all' && in_array($context, ['syntista', 'freelance', 'college', 'personal'], true)) {
                $sql .= ' AND c.context = ?';
                $params[] = $context;
            }
            if ($projectId !== '') {
                $sql .= ' AND c.project_id = ?';
                $params[] = $projectId;
            }
            if ($search !== '') {
                $like = '%' . $search . '%';
                $sql .= ' AND (c.name LIKE ? OR c.role LIKE ? OR c.phone_or_handle LIKE ? OR c.notes LIKE ?)';
                array_push($params, $like, $like, $like, $like);
            }
            $sql .= ' ORDER BY c.name ASC LIMIT 100';

            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            return ['contacts' => $stmt->fetchAll()];
        }

        case 'create_contact': {
            $cName = trim((string)($args['name'] ?? ''));
            if ($cName === '') throw new InvalidArgumentException('name is required.');
            $role = !empty($args['role']) ? trim((string)$args['role']) : null;
            $context = in_array($args['context'] ?? '', ['syntista', 'freelance', 'college', 'personal'], true) ? (string)$args['context'] : 'personal';
            $handle = !empty($args['phone_or_handle']) ? trim((string)$args['phone_or_handle']) : null;
            $projectId = !empty($args['project_id']) ? trim((string)$args['project_id']) : null;
            $notes = !empty($args['notes']) ? trim((string)$args['notes']) : null;
            $lastContacted = !empty($args['last_contacted']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$args['last_contacted']) ? (string)$args['last_contacted'] : null;

            if ($projectId !== null) {
                $chk = $db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
                $chk->execute([$projectId, $userId]);
                if (!$chk->fetch()) throw new InvalidArgumentException('Invalid project_id.');
            }

            $cid = Database::uuid();
            $db->prepare('INSERT INTO contacts (id, user_id, name, role, context, phone_or_handle, project_id, notes, last_contacted, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
               ->execute([$cid, $userId, $cName, $role, $context, $handle, $projectId, $notes, $lastContacted, $now, $now]);

            $stmt = $db->prepare('SELECT c.*, p.name as project_name FROM contacts c LEFT JOIN projects p ON c.project_id = p.id WHERE c.id = ?');
            $stmt->execute([$cid]);
            return ['created' => $stmt->fetch()];
        }

        case 'update_contact': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('SELECT * FROM contacts WHERE id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$id, $userId]);
            $existing = $stmt->fetch();
            if (!$existing) throw new InvalidArgumentException('Contact not found.');

            $cName = array_key_exists('name', $args) ? trim((string)$args['name']) : $existing['name'];
            if ($cName === '') throw new InvalidArgumentException('name cannot be empty.');
            $role = array_key_exists('role', $args) ? (trim((string)$args['role']) ?: null) : $existing['role'];
            $context = in_array($args['context'] ?? '', ['syntista', 'freelance', 'college', 'personal'], true) ? (string)$args['context'] : $existing['context'];
            $handle = array_key_exists('phone_or_handle', $args) ? (trim((string)$args['phone_or_handle']) ?: null) : $existing['phone_or_handle'];
            $projectId = array_key_exists('project_id', $args) ? (!empty($args['project_id']) ? trim((string)$args['project_id']) : null) : $existing['project_id'];
            if ($projectId !== null) {
                $chk = $db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
                $chk->execute([$projectId, $userId]);
                if (!$chk->fetch()) throw new InvalidArgumentException('Invalid project_id.');
            }
            $notes = array_key_exists('notes', $args) ? (trim((string)$args['notes']) ?: null) : $existing['notes'];
            $lastContacted = array_key_exists('last_contacted', $args)
                ? (preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string)$args['last_contacted'])) ? trim((string)$args['last_contacted']) : null)
                : $existing['last_contacted'];

            $db->prepare('UPDATE contacts SET name = ?, role = ?, context = ?, phone_or_handle = ?, project_id = ?, notes = ?, last_contacted = ?, updated_at = ? WHERE id = ? AND user_id = ?')
               ->execute([$cName, $role, $context, $handle, $projectId, $notes, $lastContacted, $now, $id, $userId]);

            $outStmt = $db->prepare('SELECT c.*, p.name as project_name FROM contacts c LEFT JOIN projects p ON c.project_id = p.id WHERE c.id = ?');
            $outStmt->execute([$id]);
            return ['updated' => $outStmt->fetch()];
        }

        case 'delete_contact': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('DELETE FROM contacts WHERE id = ? AND user_id = ?');
            $stmt->execute([$id, $userId]);
            return ['deleted' => $stmt->rowCount() > 0, 'id' => $id];
        }

        // --- PERSONAL FINANCES / LEDGER (INR) ---
        case 'list_ledger': {
            $type = (string)($args['type'] ?? 'all');
            $status = (string)($args['status'] ?? 'all');
            $projectId = trim((string)($args['project_id'] ?? ''));
            $accountId = trim((string)($args['account_id'] ?? ''));
            $month = trim((string)($args['month'] ?? ''));

            $sql = 'SELECT l.*, p.name as project_name, fa.name as account_name FROM ledger_entries l LEFT JOIN projects p ON l.project_id = p.id LEFT JOIN finance_accounts fa ON l.account_id = fa.id WHERE l.user_id = ?';
            $params = [$userId];
            if ($type !== 'all' && in_array($type, ['income', 'expense', 'receivable'], true)) {
                $sql .= ' AND l.type = ?';
                $params[] = $type;
            }
            if ($status !== 'all' && in_array($status, ['paid', 'pending'], true)) {
                $sql .= ' AND l.status = ?';
                $params[] = $status;
            }
            if ($projectId !== '') {
                $sql .= ' AND l.project_id = ?';
                $params[] = $projectId;
            }
            if ($accountId !== '') {
                $sql .= ' AND l.account_id = ?';
                $params[] = $accountId;
            }
            if (preg_match('/^\d{4}-\d{2}$/', $month)) {
                $sql .= ' AND substr(l.entry_date, 1, 7) = ?';
                $params[] = $month;
            }
            $sql .= ' ORDER BY l.entry_date DESC, l.created_at DESC LIMIT 200';

            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $entries = $stmt->fetchAll();

            $totIncome = 0.0;
            $totExpense = 0.0;
            $pendingRec = 0.0;
            foreach ($entries as &$eRow) {
                $amt = (float)$eRow['amount_inr'];
                $eRow['amount_inr'] = round($amt, 2);
                if ($eRow['type'] === 'income') {
                    $totIncome += $amt;
                } elseif ($eRow['type'] === 'expense') {
                    $totExpense += $amt;
                } elseif ($eRow['type'] === 'receivable') {
                    if ($eRow['status'] === 'paid') {
                        $totIncome += $amt;
                    } else {
                        $pendingRec += $amt;
                    }
                }
            }
            unset($eRow);

            return [
                'entries' => $entries,
                'summary' => [
                    'total_income_inr' => round($totIncome, 2),
                    'total_expense_inr' => round($totExpense, 2),
                    'pending_receivables_inr' => round($pendingRec, 2),
                    'net_inr' => round($totIncome - $totExpense, 2),
                ],
            ];
        }

        case 'create_ledger_entry': {
            $type = (string)($args['type'] ?? '');
            if (!in_array($type, ['income', 'expense', 'receivable'], true)) {
                throw new InvalidArgumentException('type must be income, expense, or receivable.');
            }
            if (!isset($args['amount_inr']) || !is_numeric($args['amount_inr'])) {
                throw new InvalidArgumentException('amount_inr is required and must be numeric.');
            }
            $amount = round((float)$args['amount_inr'], 2);
            $category = trim((string)($args['category'] ?? ''));
            $title = trim((string)($args['title'] ?? ''));
            if ($category === '' || $title === '') {
                throw new InvalidArgumentException('category and title are required.');
            }
            $projectId = !empty($args['project_id']) ? trim((string)$args['project_id']) : null;
            if ($projectId !== null) {
                $chk = $db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
                $chk->execute([$projectId, $userId]);
                if (!$chk->fetch()) throw new InvalidArgumentException('Invalid project_id.');
            }
            $accountId = !empty($args['account_id']) ? trim((string)$args['account_id']) : null;
            if ($accountId !== null) {
                $aChk = $db->prepare('SELECT id FROM finance_accounts WHERE id = ? AND user_id = ? LIMIT 1');
                $aChk->execute([$accountId, $userId]);
                if (!$aChk->fetch()) throw new InvalidArgumentException('Invalid account_id.');
            }
            $paymentMethod = in_array($args['payment_method'] ?? '', ['upi', 'bank', 'cash', 'card', 'wallet', 'other'], true) ? (string)$args['payment_method'] : 'upi';
            $defaultStatus = $type === 'receivable' ? 'pending' : 'paid';
            $status = in_array($args['status'] ?? '', ['paid', 'pending'], true) ? (string)$args['status'] : $defaultStatus;
            $entryDate = !empty($args['entry_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$args['entry_date']) ? (string)$args['entry_date'] : $today;
            $notes = !empty($args['notes']) ? trim((string)$args['notes']) : null;

            $lid = Database::uuid();
            $db->prepare('INSERT INTO ledger_entries (id, user_id, type, amount_inr, category, title, project_id, account_id, payment_method, status, entry_date, notes, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
               ->execute([$lid, $userId, $type, $amount, $category, $title, $projectId, $accountId, $paymentMethod, $status, $entryDate, $notes, $now, $now]);

            $stmt = $db->prepare('SELECT l.*, p.name as project_name, fa.name as account_name FROM ledger_entries l LEFT JOIN projects p ON l.project_id = p.id LEFT JOIN finance_accounts fa ON l.account_id = fa.id WHERE l.id = ?');
            $stmt->execute([$lid]);
            return ['created' => $stmt->fetch()];
        }

        case 'update_ledger_entry': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('SELECT * FROM ledger_entries WHERE id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$id, $userId]);
            $existing = $stmt->fetch();
            if (!$existing) throw new InvalidArgumentException('Ledger entry not found.');

            $type = in_array($args['type'] ?? '', ['income', 'expense', 'receivable'], true) ? (string)$args['type'] : $existing['type'];
            $status = in_array($args['status'] ?? '', ['paid', 'pending'], true) ? (string)$args['status'] : $existing['status'];
            $amount = array_key_exists('amount_inr', $args) ? round((float)$args['amount_inr'], 2) : (float)$existing['amount_inr'];
            $category = array_key_exists('category', $args) ? trim((string)$args['category']) : $existing['category'];
            $title = array_key_exists('title', $args) ? trim((string)$args['title']) : $existing['title'];
            if ($category === '' || $title === '') throw new InvalidArgumentException('category and title cannot be empty.');
            $projectId = array_key_exists('project_id', $args) ? (!empty($args['project_id']) ? trim((string)$args['project_id']) : null) : $existing['project_id'];
            if ($projectId !== null) {
                $chk = $db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
                $chk->execute([$projectId, $userId]);
                if (!$chk->fetch()) throw new InvalidArgumentException('Invalid project_id.');
            }
            $accountId = array_key_exists('account_id', $args) ? (!empty($args['account_id']) ? trim((string)$args['account_id']) : null) : ($existing['account_id'] ?? null);
            if ($accountId !== null) {
                $aChk = $db->prepare('SELECT id FROM finance_accounts WHERE id = ? AND user_id = ? LIMIT 1');
                $aChk->execute([$accountId, $userId]);
                if (!$aChk->fetch()) throw new InvalidArgumentException('Invalid account_id.');
            }
            $paymentMethod = in_array($args['payment_method'] ?? '', ['upi', 'bank', 'cash', 'card', 'wallet', 'other'], true) ? (string)$args['payment_method'] : ($existing['payment_method'] ?? 'upi');
            $entryDate = !empty($args['entry_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$args['entry_date']) ? (string)$args['entry_date'] : $existing['entry_date'];
            $notes = array_key_exists('notes', $args) ? (trim((string)$args['notes']) ?: null) : $existing['notes'];

            $db->prepare('UPDATE ledger_entries SET type = ?, amount_inr = ?, category = ?, title = ?, project_id = ?, account_id = ?, payment_method = ?, status = ?, entry_date = ?, notes = ?, updated_at = ? WHERE id = ? AND user_id = ?')
               ->execute([$type, $amount, $category, $title, $projectId, $accountId, $paymentMethod, $status, $entryDate, $notes, $now, $id, $userId]);

            $outStmt = $db->prepare('SELECT l.*, p.name as project_name, fa.name as account_name FROM ledger_entries l LEFT JOIN projects p ON l.project_id = p.id LEFT JOIN finance_accounts fa ON l.account_id = fa.id WHERE l.id = ?');
            $outStmt->execute([$id]);
            return ['updated' => $outStmt->fetch()];
        }

        case 'delete_ledger_entry': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('DELETE FROM ledger_entries WHERE id = ? AND user_id = ?');
            $stmt->execute([$id, $userId]);
            return ['deleted' => $stmt->rowCount() > 0, 'id' => $id];
        }

        case 'list_finance_accounts': {
            $accStmt = $db->prepare('SELECT * FROM finance_accounts WHERE user_id = ? ORDER BY is_default DESC, name ASC');
            $accStmt->execute([$userId]);
            $accounts = $accStmt->fetchAll();

            $flowStmt = $db->prepare('SELECT account_id, type, status, amount_inr FROM ledger_entries WHERE user_id = ? AND account_id IS NOT NULL');
            $flowStmt->execute([$userId]);
            $flows = [];
            foreach ($flowStmt->fetchAll() as $r) {
                $aid = (string)$r['account_id'];
                if (!isset($flows[$aid])) $flows[$aid] = 0.0;
                $amt = (float)$r['amount_inr'];
                if ($r['type'] === 'income' || ($r['type'] === 'receivable' && $r['status'] === 'paid')) {
                    $flows[$aid] += $amt;
                } elseif ($r['type'] === 'expense' && $r['status'] === 'paid') {
                    $flows[$aid] -= $amt;
                }
            }
            $totalBalance = 0.0;
            foreach ($accounts as &$acc) {
                $acc['opening_balance'] = round((float)$acc['opening_balance'], 2);
                $acc['current_balance_inr'] = round($acc['opening_balance'] + ($flows[$acc['id']] ?? 0.0), 2);
                $acc['is_default'] = (int)$acc['is_default'] === 1;
                $totalBalance += $acc['current_balance_inr'];
            }
            unset($acc);
            return ['accounts' => $accounts, 'total_balance_inr' => round($totalBalance, 2)];
        }

        case 'create_finance_account': {
            $accName = trim((string)($args['name'] ?? ''));
            if ($accName === '') throw new InvalidArgumentException('name is required.');
            $accType = in_array($args['account_type'] ?? '', ['bank', 'upi', 'cash', 'card', 'savings', 'other'], true) ? (string)$args['account_type'] : 'bank';
            $opening = isset($args['opening_balance']) && is_numeric($args['opening_balance']) ? round((float)$args['opening_balance'], 2) : 0.0;
            $isDefault = !empty($args['is_default']) ? 1 : 0;
            $notes = !empty($args['notes']) ? trim((string)$args['notes']) : null;
            if ($isDefault) {
                $db->prepare('UPDATE finance_accounts SET is_default = 0 WHERE user_id = ?')->execute([$userId]);
            }
            $aid = Database::uuid();
            $db->prepare('INSERT INTO finance_accounts (id, user_id, name, account_type, opening_balance, is_default, notes, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
               ->execute([$aid, $userId, $accName, $accType, $opening, $isDefault, $notes, $now, $now]);
            $stmt = $db->prepare('SELECT * FROM finance_accounts WHERE id = ?');
            $stmt->execute([$aid]);
            return ['created' => $stmt->fetch()];
        }

        case 'delete_finance_account': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('DELETE FROM finance_accounts WHERE id = ? AND user_id = ?');
            $stmt->execute([$id, $userId]);
            return ['deleted' => $stmt->rowCount() > 0, 'id' => $id];
        }

        case 'list_finance_budgets': {
            $month = !empty($args['month']) && preg_match('/^\d{4}-\d{2}$/', (string)$args['month']) ? (string)$args['month'] : substr($today, 0, 7);
            $bStmt = $db->prepare('SELECT * FROM finance_budgets WHERE user_id = ? AND month_key IN (?, "default") ORDER BY month_key DESC, category ASC');
            $bStmt->execute([$userId, $month]);
            $budgets = $bStmt->fetchAll();

            $sStmt = $db->prepare('SELECT category, SUM(amount_inr) as spent FROM ledger_entries WHERE user_id = ? AND type = "expense" AND substr(entry_date, 1, 7) = ? GROUP BY category');
            $sStmt->execute([$userId, $month]);
            $spentByCat = [];
            $totalSpent = 0.0;
            foreach ($sStmt->fetchAll() as $sr) {
                $amt = round((float)$sr['spent'], 2);
                $spentByCat[$sr['category']] = $amt;
                $totalSpent += $amt;
            }
            foreach ($budgets as &$bRow) {
                $bRow['limit_inr'] = round((float)$bRow['limit_inr'], 2);
                $spent = ($bRow['category'] === '_monthly_overall_') ? $totalSpent : ($spentByCat[$bRow['category']] ?? 0.0);
                $bRow['spent_inr'] = round($spent, 2);
                $bRow['remaining_inr'] = round($bRow['limit_inr'] - $spent, 2);
                $bRow['percent_used'] = $bRow['limit_inr'] > 0 ? round(($spent / $bRow['limit_inr']) * 100, 1) : 0.0;
            }
            unset($bRow);
            return ['month' => $month, 'budgets' => $budgets, 'total_spent_inr' => round($totalSpent, 2)];
        }

        case 'upsert_finance_budget': {
            $category = trim((string)($args['category'] ?? '_monthly_overall_'));
            if ($category === '') $category = '_monthly_overall_';
            $monthKey = trim((string)($args['month_key'] ?? 'default'));
            if ($monthKey !== 'default' && !preg_match('/^\d{4}-\d{2}$/', $monthKey)) {
                $monthKey = 'default';
            }
            if (!isset($args['limit_inr']) || !is_numeric($args['limit_inr']) || (float)$args['limit_inr'] <= 0) {
                throw new InvalidArgumentException('limit_inr must be a positive number.');
            }
            $limit = round((float)$args['limit_inr'], 2);
            $chk = $db->prepare('SELECT id FROM finance_budgets WHERE user_id = ? AND category = ? AND month_key = ? LIMIT 1');
            $chk->execute([$userId, $category, $monthKey]);
            $existingId = $chk->fetchColumn();
            if ($existingId) {
                $db->prepare('UPDATE finance_budgets SET limit_inr = ?, updated_at = ? WHERE id = ?')
                   ->execute([$limit, $now, $existingId]);
                $bid = $existingId;
                $action = 'updated';
            } else {
                $bid = Database::uuid();
                $db->prepare('INSERT INTO finance_budgets (id, user_id, category, month_key, limit_inr, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                   ->execute([$bid, $userId, $category, $monthKey, $limit, $now, $now]);
                $action = 'created';
            }
            $out = $db->prepare('SELECT * FROM finance_budgets WHERE id = ?');
            $out->execute([$bid]);
            return ['upserted' => $out->fetch(), 'action' => $action];
        }

        // --- VAULT SNIPPETS ---
        case 'search_vault': {
            $query = trim((string)($args['query'] ?? ''));
            $type = (string)($args['type'] ?? 'all');
            $projectId = trim((string)($args['project_id'] ?? ''));

            $sql = 'SELECT v.*, p.name as project_name FROM vault_snippets v LEFT JOIN projects p ON v.project_id = p.id WHERE v.user_id = ?';
            $params = [$userId];
            if ($type !== 'all' && in_array($type, ['env_var', 'ssh_command', 'sql_snippet', 'credential_ref', 'architecture_note'], true)) {
                $sql .= ' AND v.type = ?';
                $params[] = $type;
            }
            if ($projectId !== '') {
                $sql .= ' AND v.project_id = ?';
                $params[] = $projectId;
            }
            if ($query !== '') {
                $like = '%' . $query . '%';
                $sql .= ' AND (v.title LIKE ? OR v.tags LIKE ? OR v.content LIKE ?)';
                array_push($params, $like, $like, $like);
            }
            $sql .= ' ORDER BY v.updated_at DESC LIMIT 100';

            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            return ['snippets' => $stmt->fetchAll()];
        }

        case 'create_vault_snippet': {
            $title = trim((string)($args['title'] ?? ''));
            $type = (string)($args['type'] ?? '');
            $content = (string)($args['content'] ?? '');
            if ($title === '' || trim($content) === '') {
                throw new InvalidArgumentException('title and content are required.');
            }
            if (!in_array($type, ['env_var', 'ssh_command', 'sql_snippet', 'credential_ref', 'architecture_note'], true)) {
                throw new InvalidArgumentException('type must be env_var, ssh_command, sql_snippet, credential_ref, or architecture_note.');
            }
            $projectId = !empty($args['project_id']) ? trim((string)$args['project_id']) : null;
            if ($projectId !== null) {
                $chk = $db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
                $chk->execute([$projectId, $userId]);
                if (!$chk->fetch()) throw new InvalidArgumentException('Invalid project_id.');
            }
            $tags = !empty($args['tags']) ? trim((string)$args['tags']) : null;

            $vid = Database::uuid();
            $db->prepare('INSERT INTO vault_snippets (id, user_id, title, type, project_id, content, tags, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
               ->execute([$vid, $userId, $title, $type, $projectId, $content, $tags, $now, $now]);

            $stmt = $db->prepare('SELECT v.*, p.name as project_name FROM vault_snippets v LEFT JOIN projects p ON v.project_id = p.id WHERE v.id = ?');
            $stmt->execute([$vid]);
            return ['created' => $stmt->fetch()];
        }

        case 'update_vault_snippet': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('SELECT * FROM vault_snippets WHERE id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$id, $userId]);
            $existing = $stmt->fetch();
            if (!$existing) throw new InvalidArgumentException('Vault snippet not found.');

            $title = array_key_exists('title', $args) ? trim((string)$args['title']) : $existing['title'];
            if ($title === '') throw new InvalidArgumentException('title cannot be empty.');
            $type = in_array($args['type'] ?? '', ['env_var', 'ssh_command', 'sql_snippet', 'credential_ref', 'architecture_note'], true) ? (string)$args['type'] : $existing['type'];
            $content = array_key_exists('content', $args) ? (string)$args['content'] : $existing['content'];
            if (trim($content) === '') throw new InvalidArgumentException('content cannot be empty.');
            $projectId = array_key_exists('project_id', $args) ? (!empty($args['project_id']) ? trim((string)$args['project_id']) : null) : $existing['project_id'];
            if ($projectId !== null) {
                $chk = $db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
                $chk->execute([$projectId, $userId]);
                if (!$chk->fetch()) throw new InvalidArgumentException('Invalid project_id.');
            }
            $tags = array_key_exists('tags', $args) ? (trim((string)$args['tags']) ?: null) : $existing['tags'];

            $db->prepare('UPDATE vault_snippets SET title = ?, type = ?, project_id = ?, content = ?, tags = ?, updated_at = ? WHERE id = ? AND user_id = ?')
               ->execute([$title, $type, $projectId, $content, $tags, $now, $id, $userId]);

            $outStmt = $db->prepare('SELECT v.*, p.name as project_name FROM vault_snippets v LEFT JOIN projects p ON v.project_id = p.id WHERE v.id = ?');
            $outStmt->execute([$id]);
            return ['updated' => $outStmt->fetch()];
        }

        case 'delete_vault_snippet': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('DELETE FROM vault_snippets WHERE id = ? AND user_id = ?');
            $stmt->execute([$id, $userId]);
            return ['deleted' => $stmt->rowCount() > 0, 'id' => $id];
        }

        // --- DAILY JOURNAL LOGS ---
        case 'list_daily_logs': {
            $date = trim((string)($args['date'] ?? ''));
            $limit = max(1, min(90, (int)($args['limit'] ?? 14)));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $stmt = $db->prepare('SELECT * FROM daily_logs WHERE user_id = ? AND log_date = ? LIMIT 1');
                $stmt->execute([$userId, $date]);
                return ['daily_logs' => $stmt->fetchAll()];
            }
            $stmt = $db->prepare("SELECT * FROM daily_logs WHERE user_id = ? ORDER BY log_date DESC LIMIT {$limit}");
            $stmt->execute([$userId]);
            return ['daily_logs' => $stmt->fetchAll()];
        }

        case 'upsert_daily_log': {
            $logDate = !empty($args['log_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$args['log_date']) ? (string)$args['log_date'] : $today;
            $energy = (int)($args['energy_level'] ?? 0);
            if ($energy < 1 || $energy > 5) {
                throw new InvalidArgumentException('energy_level must be an integer from 1 to 5.');
            }
            $win = array_key_exists('win_of_the_day', $args) ? (trim((string)$args['win_of_the_day']) ?: null) : null;
            $blocker = array_key_exists('blocker', $args) ? (trim((string)$args['blocker']) ?: null) : null;
            $reflection = array_key_exists('reflection', $args) ? (trim((string)$args['reflection']) ?: null) : null;

            $chk = $db->prepare('SELECT * FROM daily_logs WHERE user_id = ? AND log_date = ? LIMIT 1');
            $chk->execute([$userId, $logDate]);
            $existing = $chk->fetch();

            if ($existing) {
                $finalWin = array_key_exists('win_of_the_day', $args) ? $win : $existing['win_of_the_day'];
                $finalBlocker = array_key_exists('blocker', $args) ? $blocker : $existing['blocker'];
                $finalRef = array_key_exists('reflection', $args) ? $reflection : $existing['reflection'];
                $db->prepare('UPDATE daily_logs SET energy_level = ?, win_of_the_day = ?, blocker = ?, reflection = ?, updated_at = ? WHERE id = ?')
                   ->execute([$energy, $finalWin, $finalBlocker, $finalRef, $now, $existing['id']]);
                $did = $existing['id'];
            } else {
                $did = Database::uuid();
                $db->prepare('INSERT INTO daily_logs (id, user_id, log_date, energy_level, win_of_the_day, blocker, reflection, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                   ->execute([$did, $userId, $logDate, $energy, $win, $blocker, $reflection, $now, $now]);
            }

            $outStmt = $db->prepare('SELECT * FROM daily_logs WHERE id = ?');
            $outStmt->execute([$did]);
            return ['upserted' => $outStmt->fetch(), 'action' => $existing ? 'updated' : 'created'];
        }

        // --- ACADEMIC TRACKER (IGNOU BCA) ---
        case 'list_academic_items': {
            $semester = isset($args['semester']) && $args['semester'] !== '' ? (int)$args['semester'] : null;
            $status = (string)($args['status'] ?? 'all');
            $itemType = (string)($args['item_type'] ?? 'all');

            $sql = 'SELECT * FROM academic_tracker WHERE user_id = ?';
            $params = [$userId];
            if ($semester !== null && $semester > 0) {
                $sql .= ' AND semester = ?';
                $params[] = $semester;
            }
            if ($status !== 'all' && in_array($status, ['pending', 'in_progress', 'submitted', 'completed', 'graded'], true)) {
                $sql .= ' AND status = ?';
                $params[] = $status;
            }
            if ($itemType !== 'all' && in_array($itemType, ['assignment', 'lab', 'exam', 're_registration'], true)) {
                $sql .= ' AND item_type = ?';
                $params[] = $itemType;
            }
            $sql .= ' ORDER BY semester ASC, CASE WHEN due_date IS NULL THEN 1 ELSE 0 END, due_date ASC, course_code ASC LIMIT 150';

            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            return ['academic_items' => $stmt->fetchAll()];
        }

        case 'create_academic_item': {
            $courseCode = strtoupper(trim((string)($args['course_code'] ?? '')));
            $itemType = (string)($args['item_type'] ?? '');
            if ($courseCode === '') throw new InvalidArgumentException('course_code is required.');
            if (!in_array($itemType, ['assignment', 'lab', 'exam', 're_registration'], true)) {
                throw new InvalidArgumentException('item_type must be assignment, lab, exam, or re_registration.');
            }
            $courseTitle = !empty($args['course_title']) ? trim((string)$args['course_title']) : null;
            $semester = max(1, min(12, (int)($args['semester'] ?? 1)));
            $dueDate = !empty($args['due_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$args['due_date']) ? (string)$args['due_date'] : null;
            $status = in_array($args['status'] ?? '', ['pending', 'in_progress', 'submitted', 'completed', 'graded'], true) ? (string)$args['status'] : 'pending';
            $score = !empty($args['score']) ? trim((string)$args['score']) : null;
            $notes = !empty($args['notes']) ? trim((string)$args['notes']) : null;

            $aid = Database::uuid();
            $db->prepare('INSERT INTO academic_tracker (id, user_id, course_code, course_title, semester, item_type, due_date, status, score, notes, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
               ->execute([$aid, $userId, $courseCode, $courseTitle, $semester, $itemType, $dueDate, $status, $score, $notes, $now, $now]);

            $stmt = $db->prepare('SELECT * FROM academic_tracker WHERE id = ?');
            $stmt->execute([$aid]);
            return ['created' => $stmt->fetch()];
        }

        case 'update_academic_item': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('SELECT * FROM academic_tracker WHERE id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$id, $userId]);
            $existing = $stmt->fetch();
            if (!$existing) throw new InvalidArgumentException('Academic item not found.');

            $courseCode = array_key_exists('course_code', $args) ? strtoupper(trim((string)$args['course_code'])) : $existing['course_code'];
            if ($courseCode === '') throw new InvalidArgumentException('course_code cannot be empty.');
            $courseTitle = array_key_exists('course_title', $args) ? (trim((string)$args['course_title']) ?: null) : $existing['course_title'];
            $semester = array_key_exists('semester', $args) ? max(1, min(12, (int)$args['semester'])) : (int)$existing['semester'];
            $itemType = in_array($args['item_type'] ?? '', ['assignment', 'lab', 'exam', 're_registration'], true) ? (string)$args['item_type'] : $existing['item_type'];
            $dueDate = array_key_exists('due_date', $args)
                ? (preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string)$args['due_date'])) ? trim((string)$args['due_date']) : null)
                : $existing['due_date'];
            $status = in_array($args['status'] ?? '', ['pending', 'in_progress', 'submitted', 'completed', 'graded'], true) ? (string)$args['status'] : $existing['status'];
            $score = array_key_exists('score', $args) ? (trim((string)$args['score']) ?: null) : $existing['score'];
            $notes = array_key_exists('notes', $args) ? (trim((string)$args['notes']) ?: null) : $existing['notes'];

            $db->prepare('UPDATE academic_tracker SET course_code = ?, course_title = ?, semester = ?, item_type = ?, due_date = ?, status = ?, score = ?, notes = ?, updated_at = ? WHERE id = ? AND user_id = ?')
               ->execute([$courseCode, $courseTitle, $semester, $itemType, $dueDate, $status, $score, $notes, $now, $id, $userId]);

            $stmt->execute([$id, $userId]);
            return ['updated' => $stmt->fetch()];
        }

        case 'delete_academic_item': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('DELETE FROM academic_tracker WHERE id = ? AND user_id = ?');
            $stmt->execute([$id, $userId]);
            return ['deleted' => $stmt->rowCount() > 0, 'id' => $id];
        }

        // --- MAINTENANCE LOGS (PHYSICAL ASSETS & VEHICLES) ---
        case 'list_maintenance_logs': {
            $asset = trim((string)($args['asset_name'] ?? ''));
            $upcomingOnly = !empty($args['upcoming_only']);

            $sql = 'SELECT * FROM maintenance_logs WHERE user_id = ?';
            $params = [$userId];
            if ($asset !== '') {
                $sql .= ' AND asset_name LIKE ?';
                $params[] = '%' . $asset . '%';
            }
            if ($upcomingOnly) {
                $sql .= ' AND next_due_date IS NOT NULL ORDER BY next_due_date ASC LIMIT 100';
            } else {
                $sql .= ' ORDER BY performed_date DESC, created_at DESC LIMIT 100';
            }

            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            return ['maintenance_logs' => $stmt->fetchAll()];
        }

        case 'create_maintenance_log': {
            $assetName = trim((string)($args['asset_name'] ?? ''));
            $serviceType = trim((string)($args['service_type'] ?? ''));
            if ($assetName === '' || $serviceType === '') {
                throw new InvalidArgumentException('asset_name and service_type are required.');
            }
            $metric = !empty($args['odometer_or_metric']) ? trim((string)$args['odometer_or_metric']) : null;
            $performed = !empty($args['performed_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$args['performed_date']) ? (string)$args['performed_date'] : $today;
            $nextDue = !empty($args['next_due_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$args['next_due_date']) ? (string)$args['next_due_date'] : null;
            $cost = isset($args['cost_inr']) && $args['cost_inr'] !== '' && is_numeric($args['cost_inr']) ? round((float)$args['cost_inr'], 2) : null;
            $notes = !empty($args['notes']) ? trim((string)$args['notes']) : null;

            $mid = Database::uuid();
            $db->prepare('INSERT INTO maintenance_logs (id, user_id, asset_name, service_type, odometer_or_metric, performed_date, next_due_date, cost_inr, notes, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
               ->execute([$mid, $userId, $assetName, $serviceType, $metric, $performed, $nextDue, $cost, $notes, $now, $now]);

            $stmt = $db->prepare('SELECT * FROM maintenance_logs WHERE id = ?');
            $stmt->execute([$mid]);
            return ['created' => $stmt->fetch()];
        }

        case 'update_maintenance_log': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('SELECT * FROM maintenance_logs WHERE id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$id, $userId]);
            $existing = $stmt->fetch();
            if (!$existing) throw new InvalidArgumentException('Maintenance log not found.');

            $assetName = array_key_exists('asset_name', $args) ? trim((string)$args['asset_name']) : $existing['asset_name'];
            $serviceType = array_key_exists('service_type', $args) ? trim((string)$args['service_type']) : $existing['service_type'];
            if ($assetName === '' || $serviceType === '') throw new InvalidArgumentException('asset_name and service_type cannot be empty.');
            $metric = array_key_exists('odometer_or_metric', $args) ? (trim((string)$args['odometer_or_metric']) ?: null) : $existing['odometer_or_metric'];
            $performed = !empty($args['performed_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$args['performed_date']) ? (string)$args['performed_date'] : $existing['performed_date'];
            $nextDue = array_key_exists('next_due_date', $args)
                ? (preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string)$args['next_due_date'])) ? trim((string)$args['next_due_date']) : null)
                : $existing['next_due_date'];
            $cost = array_key_exists('cost_inr', $args)
                ? ($args['cost_inr'] !== null && $args['cost_inr'] !== '' && is_numeric($args['cost_inr']) ? round((float)$args['cost_inr'], 2) : null)
                : $existing['cost_inr'];
            $notes = array_key_exists('notes', $args) ? (trim((string)$args['notes']) ?: null) : $existing['notes'];

            $db->prepare('UPDATE maintenance_logs SET asset_name = ?, service_type = ?, odometer_or_metric = ?, performed_date = ?, next_due_date = ?, cost_inr = ?, notes = ?, updated_at = ? WHERE id = ? AND user_id = ?')
               ->execute([$assetName, $serviceType, $metric, $performed, $nextDue, $cost, $notes, $now, $id, $userId]);

            $stmt->execute([$id, $userId]);
            return ['updated' => $stmt->fetch()];
        }

        case 'delete_maintenance_log': {
            $id = trim((string)($args['id'] ?? ''));
            $stmt = $db->prepare('DELETE FROM maintenance_logs WHERE id = ? AND user_id = ?');
            $stmt->execute([$id, $userId]);
            return ['deleted' => $stmt->rowCount() > 0, 'id' => $id];
        }

        default:
            throw new RuntimeException('Unknown MCP tool: ' . $name);
    }
}

function handleMcpJsonRpcRequest(PDO $db, array $user, array $req): ?array
{
    $id = $req['id'] ?? null;
    $method = (string)($req['method'] ?? '');
    $params = is_array($req['params'] ?? null) ? $req['params'] : [];

    // Notifications (no id) require no JSON-RPC response body
    if ($id === null && str_starts_with($method, 'notifications/')) {
        return null;
    }

    try {
        switch ($method) {
            case 'initialize': {
                $clientProto = (string)($params['protocolVersion'] ?? '2024-11-05');
                $supported = ['2024-11-05', '2025-03-26', '2025-06-18'];
                $proto = in_array($clientProto, $supported, true) ? $clientProto : '2024-11-05';
                return [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => [
                        'protocolVersion' => $proto,
                        'capabilities' => [
                            'tools' => ['listChanged' => false],
                        ],
                        'serverInfo' => [
                            'name' => 'doto-mcp',
                            'version' => '1.0.0',
                        ],
                        'instructions' => 'DOTO Personal Work OS MCP server. Use get_workspace_overview first to see active tasks, hardware/software projects, goals, ideas, books, habits, sleep logs, and learning roadmaps before editing or creating items. For learning roadmaps, always prefer a single atomic call with create_learning_roadmap (passing the full ordered topics array) or add_learning_topics (for bulk additions) instead of firing parallel add_learning_topic calls.',
                    ],
                ];
            }

            case 'ping':
                return ['jsonrpc' => '2.0', 'id' => $id, 'result' => new stdClass()];

            case 'tools/list':
                return [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => [
                        'tools' => getMcpToolsCatalog(),
                    ],
                ];

            case 'tools/call': {
                $toolName = (string)($params['name'] ?? '');
                $rawArgs = $params['arguments'] ?? [];
                if (is_string($rawArgs)) {
                    $decodedArgs = json_decode($rawArgs, true);
                    $toolArgs = is_array($decodedArgs) ? $decodedArgs : [];
                } else {
                    $toolArgs = is_array($rawArgs) ? $rawArgs : [];
                }
                try {
                    $output = executeMcpTool($db, $user, $toolName, $toolArgs);
                    $encodedOutput = json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
                    if ($encodedOutput === false) {
                        $encodedOutput = '{"ok":true}';
                    }
                    return [
                        'jsonrpc' => '2.0',
                        'id' => $id,
                        'result' => [
                            'content' => [
                                [
                                    'type' => 'text',
                                    'text' => $encodedOutput,
                                ],
                            ],
                            'isError' => false,
                        ],
                    ];
                } catch (Throwable $toolErr) {
                    return [
                        'jsonrpc' => '2.0',
                        'id' => $id,
                        'result' => [
                            'content' => [
                                [
                                    'type' => 'text',
                                    'text' => 'Error: ' . $toolErr->getMessage(),
                                ],
                            ],
                            'isError' => true,
                        ],
                    ];
                }
            }

            default:
                return [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'error' => [
                        'code' => -32601,
                        'message' => 'Method not found: ' . $method,
                    ],
                ];
        }
    } catch (Throwable $e) {
        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => [
                'code' => -32603,
                'message' => $e->getMessage(),
            ],
        ];
    }
}
