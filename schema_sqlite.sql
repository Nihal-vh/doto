-- DOTO Personal Work OS - SQLite Schema
PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS users (
  id TEXT PRIMARY KEY NOT NULL,
  email TEXT NOT NULL UNIQUE,
  name TEXT NOT NULL,
  password_hash TEXT NOT NULL,
  avatar_url TEXT DEFAULT NULL,
  preferences TEXT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS projects (
  id TEXT PRIMARY KEY NOT NULL,
  user_id TEXT NOT NULL,
  name TEXT NOT NULL,
  description TEXT DEFAULT NULL,
  status TEXT NOT NULL DEFAULT 'in_progress',
  priority TEXT NOT NULL DEFAULT 'medium',
  category TEXT DEFAULT NULL,
  project_type TEXT NOT NULL DEFAULT 'software',
  project_scope TEXT NOT NULL DEFAULT 'personal',
  client_name TEXT DEFAULT NULL,
  resume_next_action TEXT DEFAULT NULL,
  continuity_notes TEXT DEFAULT NULL,
  last_worked_on DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_projects_user_status ON projects (user_id, status);

CREATE TABLE IF NOT EXISTS milestones (
  id TEXT PRIMARY KEY NOT NULL,
  project_id TEXT NOT NULL,
  title TEXT NOT NULL,
  description TEXT DEFAULT NULL,
  target_date DATE DEFAULT NULL,
  status TEXT NOT NULL DEFAULT 'pending',
  sort_order INTEGER NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_milestones_project ON milestones (project_id);

CREATE TABLE IF NOT EXISTS tasks (
  id TEXT PRIMARY KEY NOT NULL,
  milestone_id TEXT NOT NULL,
  title TEXT NOT NULL,
  notes TEXT DEFAULT NULL,
  completed INTEGER NOT NULL DEFAULT 0,
  completed_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (milestone_id) REFERENCES milestones (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_tasks_milestone ON tasks (milestone_id);

CREATE TABLE IF NOT EXISTS project_sessions (
  id TEXT PRIMARY KEY NOT NULL,
  project_id TEXT NOT NULL,
  user_id TEXT NOT NULL,
  summary TEXT NOT NULL,
  next_action TEXT DEFAULT NULL,
  next_session_notes TEXT DEFAULT NULL,
  duration_minutes INTEGER DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_sessions_project ON project_sessions (project_id, created_at);

CREATE TABLE IF NOT EXISTS learning_items (
  id TEXT PRIMARY KEY NOT NULL,
  user_id TEXT NOT NULL,
  title TEXT NOT NULL,
  description TEXT DEFAULT NULL,
  category TEXT DEFAULT NULL,
  status TEXT NOT NULL DEFAULT 'in_progress',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_learning_user ON learning_items (user_id, status);

CREATE TABLE IF NOT EXISTS learning_topics (
  id TEXT PRIMARY KEY NOT NULL,
  learning_id TEXT NOT NULL,
  phase TEXT DEFAULT NULL,
  title TEXT NOT NULL,
  description TEXT DEFAULT NULL,
  key_concepts TEXT DEFAULT NULL,
  estimated_time TEXT DEFAULT NULL,
  is_milestone INTEGER NOT NULL DEFAULT 0,
  completed INTEGER NOT NULL DEFAULT 0,
  completed_at DATETIME DEFAULT NULL,
  order_index INTEGER NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (learning_id) REFERENCES learning_items (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_topics_learning ON learning_topics (learning_id);

CREATE TABLE IF NOT EXISTS learning_resources (
  id TEXT PRIMARY KEY NOT NULL,
  topic_id TEXT NOT NULL,
  title TEXT NOT NULL,
  type TEXT NOT NULL DEFAULT 'video',
  url TEXT DEFAULT NULL,
  last_timestamp_seconds INTEGER NOT NULL DEFAULT 0,
  completed INTEGER NOT NULL DEFAULT 0,
  order_index INTEGER NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (topic_id) REFERENCES learning_topics (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_resources_topic ON learning_resources (topic_id);

CREATE TABLE IF NOT EXISTS reading_items (
  id TEXT PRIMARY KEY NOT NULL,
  user_id TEXT NOT NULL,
  title TEXT NOT NULL,
  author TEXT DEFAULT NULL,
  cover_url TEXT DEFAULT NULL,
  format TEXT NOT NULL DEFAULT 'book',
  status TEXT NOT NULL DEFAULT 'reading',
  total_pages INTEGER DEFAULT NULL,
  current_page INTEGER NOT NULL DEFAULT 0,
  next_reading_goal TEXT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_readings_user ON reading_items (user_id, status);

CREATE TABLE IF NOT EXISTS todos (
  id TEXT PRIMARY KEY NOT NULL,
  user_id TEXT NOT NULL,
  project_id TEXT DEFAULT NULL,
  title TEXT NOT NULL,
  notes TEXT DEFAULT NULL,
  target_date DATE NOT NULL,
  priority TEXT NOT NULL DEFAULT 'medium',
  completed INTEGER NOT NULL DEFAULT 0,
  completed_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_todos_user_date ON todos (user_id, target_date, completed);

CREATE TABLE IF NOT EXISTS reminders (
  id TEXT PRIMARY KEY NOT NULL,
  user_id TEXT NOT NULL,
  todo_id TEXT DEFAULT NULL,
  type TEXT NOT NULL DEFAULT 'task',
  title TEXT NOT NULL,
  remind_at DATETIME NOT NULL,
  is_read INTEGER NOT NULL DEFAULT 0,
  action_url TEXT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  FOREIGN KEY (todo_id) REFERENCES todos (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_reminders_user ON reminders (user_id, remind_at, is_read);

CREATE TABLE IF NOT EXISTS project_parts (
  id TEXT PRIMARY KEY NOT NULL,
  project_id TEXT NOT NULL,
  name TEXT NOT NULL,
  quantity INTEGER NOT NULL DEFAULT 1,
  status TEXT NOT NULL DEFAULT 'needed',
  price TEXT DEFAULT NULL,
  url TEXT DEFAULT NULL,
  notes TEXT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_parts_project ON project_parts (project_id);

CREATE TABLE IF NOT EXISTS goals (
  id TEXT PRIMARY KEY NOT NULL,
  user_id TEXT NOT NULL,
  project_id TEXT DEFAULT NULL,
  title TEXT NOT NULL,
  description TEXT DEFAULT NULL,
  horizon TEXT NOT NULL DEFAULT 'short',
  category TEXT NOT NULL DEFAULT 'general',
  status TEXT NOT NULL DEFAULT 'active',
  start_value REAL DEFAULT NULL,
  current_value REAL DEFAULT NULL,
  target_value REAL DEFAULT NULL,
  unit TEXT DEFAULT NULL,
  target_date DATE DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_goals_user ON goals (user_id, horizon, status);

CREATE TABLE IF NOT EXISTS goal_items (
  id TEXT PRIMARY KEY NOT NULL,
  goal_id TEXT NOT NULL,
  title TEXT NOT NULL,
  item_type TEXT NOT NULL DEFAULT 'step',
  quantity INTEGER NOT NULL DEFAULT 1,
  completed INTEGER NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (goal_id) REFERENCES goals (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_goal_items_goal ON goal_items (goal_id);

CREATE TABLE IF NOT EXISTS ideas (
  id TEXT PRIMARY KEY NOT NULL,
  user_id TEXT NOT NULL,
  title TEXT NOT NULL,
  content TEXT DEFAULT NULL,
  category TEXT NOT NULL DEFAULT 'general',
  stage TEXT NOT NULL DEFAULT 'spark',
  is_pinned INTEGER NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_ideas_user ON ideas (user_id, is_pinned, updated_at);

CREATE TABLE IF NOT EXISTS oauth_clients (
  id TEXT PRIMARY KEY NOT NULL,
  user_id TEXT DEFAULT NULL,
  client_id TEXT NOT NULL UNIQUE,
  client_secret_hash TEXT DEFAULT NULL,
  client_name TEXT NOT NULL DEFAULT 'Gemini MCP Client',
  redirect_uris TEXT NOT NULL,
  is_dynamic INTEGER NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS oauth_codes (
  id TEXT PRIMARY KEY NOT NULL,
  code_hash TEXT NOT NULL UNIQUE,
  client_id TEXT NOT NULL,
  user_id TEXT NOT NULL,
  redirect_uri TEXT NOT NULL,
  scope TEXT NOT NULL DEFAULT 'doto:read doto:write',
  code_challenge TEXT DEFAULT NULL,
  code_challenge_method TEXT DEFAULT NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS habits (
  id TEXT PRIMARY KEY NOT NULL,
  user_id TEXT NOT NULL,
  title TEXT NOT NULL,
  target_time TEXT DEFAULT NULL,
  category TEXT NOT NULL DEFAULT 'routine',
  is_active INTEGER NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_habits_user ON habits (user_id, is_active);

CREATE TABLE IF NOT EXISTS habit_logs (
  id TEXT PRIMARY KEY NOT NULL,
  habit_id TEXT NOT NULL,
  user_id TEXT NOT NULL,
  log_date DATE NOT NULL,
  status TEXT NOT NULL DEFAULT 'done',
  miss_reason TEXT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (habit_id, log_date),
  FOREIGN KEY (habit_id) REFERENCES habits (id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_habit_logs_user_date ON habit_logs (user_id, log_date);

CREATE TABLE IF NOT EXISTS sleep_logs (
  id TEXT PRIMARY KEY NOT NULL,
  user_id TEXT NOT NULL,
  sleep_date DATE NOT NULL,
  bedtime TEXT NOT NULL,
  wake_time TEXT DEFAULT NULL,
  note TEXT DEFAULT NULL,
  logged_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (user_id, sleep_date),
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_sleep_user_date ON sleep_logs (user_id, sleep_date);

CREATE TABLE IF NOT EXISTS push_subscriptions (
  id TEXT PRIMARY KEY NOT NULL,
  user_id TEXT NOT NULL,
  endpoint TEXT NOT NULL,
  endpoint_hash TEXT NOT NULL,
  p256dh TEXT NOT NULL,
  auth_token TEXT NOT NULL,
  device_label TEXT DEFAULT NULL,
  device_type TEXT NOT NULL DEFAULT 'desktop',
  user_agent TEXT DEFAULT NULL,
  last_sent_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (endpoint_hash),
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_push_user ON push_subscriptions (user_id);

CREATE TABLE IF NOT EXISTS contacts (
  id TEXT PRIMARY KEY NOT NULL,
  user_id TEXT NOT NULL,
  name TEXT NOT NULL,
  role TEXT DEFAULT NULL,
  context TEXT NOT NULL DEFAULT 'personal',
  phone_or_handle TEXT DEFAULT NULL,
  project_id TEXT DEFAULT NULL,
  notes TEXT DEFAULT NULL,
  last_contacted DATE DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_contacts_user ON contacts (user_id, context);
CREATE INDEX IF NOT EXISTS idx_contacts_project ON contacts (project_id);

CREATE TABLE IF NOT EXISTS project_contacts (
  id TEXT PRIMARY KEY NOT NULL,
  project_id TEXT NOT NULL,
  contact_id TEXT NOT NULL,
  relationship_note TEXT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (project_id, contact_id),
  FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE CASCADE,
  FOREIGN KEY (contact_id) REFERENCES contacts (id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS finance_accounts (
  id TEXT PRIMARY KEY NOT NULL,
  user_id TEXT NOT NULL,
  name TEXT NOT NULL,
  account_type TEXT NOT NULL DEFAULT 'bank',
  opening_balance REAL NOT NULL DEFAULT 0.00,
  is_default INTEGER NOT NULL DEFAULT 0,
  notes TEXT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_fin_acc_user ON finance_accounts (user_id, is_default);

CREATE TABLE IF NOT EXISTS finance_budgets (
  id TEXT PRIMARY KEY NOT NULL,
  user_id TEXT NOT NULL,
  category TEXT NOT NULL,
  month_key TEXT NOT NULL DEFAULT 'default',
  limit_inr REAL NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (user_id, category, month_key),
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_fin_budget_user ON finance_budgets (user_id);

CREATE TABLE IF NOT EXISTS ledger_entries (
  id TEXT PRIMARY KEY NOT NULL,
  user_id TEXT NOT NULL,
  type TEXT NOT NULL,
  amount_inr REAL NOT NULL,
  category TEXT NOT NULL,
  title TEXT NOT NULL,
  project_id TEXT DEFAULT NULL,
  account_id TEXT DEFAULT NULL,
  payment_method TEXT DEFAULT 'upi',
  status TEXT NOT NULL DEFAULT 'paid',
  entry_date DATE NOT NULL,
  notes TEXT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE SET NULL,
  FOREIGN KEY (account_id) REFERENCES finance_accounts (id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_ledger_user_date ON ledger_entries (user_id, entry_date);
CREATE INDEX IF NOT EXISTS idx_ledger_user_type_status ON ledger_entries (user_id, type, status);
CREATE INDEX IF NOT EXISTS idx_ledger_account ON ledger_entries (account_id);

CREATE TABLE IF NOT EXISTS vault_snippets (
  id TEXT PRIMARY KEY NOT NULL,
  user_id TEXT NOT NULL,
  title TEXT NOT NULL,
  type TEXT NOT NULL,
  project_id TEXT DEFAULT NULL,
  content TEXT NOT NULL,
  tags TEXT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  FOREIGN KEY (project_id) REFERENCES projects (id) ON DELETE SET NULL
);
CREATE INDEX IF NOT EXISTS idx_vault_user_type ON vault_snippets (user_id, type);
CREATE INDEX IF NOT EXISTS idx_vault_title_tags ON vault_snippets (title, tags);

CREATE TABLE IF NOT EXISTS daily_logs (
  id TEXT PRIMARY KEY NOT NULL,
  user_id TEXT NOT NULL,
  log_date DATE NOT NULL,
  energy_level INTEGER NOT NULL,
  win_of_the_day TEXT DEFAULT NULL,
  blocker TEXT DEFAULT NULL,
  reflection TEXT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE (user_id, log_date),
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_daily_logs_user ON daily_logs (user_id, log_date);

CREATE TABLE IF NOT EXISTS academic_tracker (
  id TEXT PRIMARY KEY NOT NULL,
  user_id TEXT NOT NULL,
  course_code TEXT NOT NULL,
  course_title TEXT DEFAULT NULL,
  semester INTEGER NOT NULL DEFAULT 1,
  item_type TEXT NOT NULL,
  due_date DATE DEFAULT NULL,
  status TEXT NOT NULL DEFAULT 'pending',
  score TEXT DEFAULT NULL,
  notes TEXT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_academic_user_sem ON academic_tracker (user_id, semester, status);
CREATE INDEX IF NOT EXISTS idx_academic_due ON academic_tracker (user_id, due_date);

CREATE TABLE IF NOT EXISTS maintenance_logs (
  id TEXT PRIMARY KEY NOT NULL,
  user_id TEXT NOT NULL,
  asset_name TEXT NOT NULL,
  service_type TEXT NOT NULL,
  odometer_or_metric TEXT DEFAULT NULL,
  performed_date DATE NOT NULL,
  next_due_date DATE DEFAULT NULL,
  cost_inr REAL DEFAULT NULL,
  notes TEXT DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_maintenance_user_asset ON maintenance_logs (user_id, asset_name);
CREATE INDEX IF NOT EXISTS idx_maintenance_due ON maintenance_logs (user_id, next_due_date);
