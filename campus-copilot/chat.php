<?php
// ============================================================
// Campus Copilot — chat.php (Phase 3 ChatGPT-Style Workspace)
// Persistent threads sidebar + student-data-aware AI chat +
// link to Assignment Helper (before/after diff review).
// ============================================================
require_once __DIR__ . '/includes/auth.php';
require_login();
$u = current_user();

$layout = 'app';
$pageTitle = 'AI Assistant';
$active = 'chat';
require_once __DIR__ . '/includes/header.php';
?>
    <div class="page-head">
        <div>
            <span class="eyebrow">AI Workspace · English &amp; Roman Urdu</span>
            <h1 class="page-title">Campus Copilot AI Assistant</h1>
            <p class="subtitle">Ask in English or Roman Urdu — answers directly from your own timetable, assignments, attendance, and fee status.</p>
        </div>
        <div class="page-actions">
            <a href="assignment_helper.php" class="btn secondary small">Open Assignment Helper &rarr;</a>
        </div>
    </div>

    <div class="chatgpt-shell" id="chatApp" data-csrf="<?php echo h(csrf_token()); ?>" data-user-name="<?php echo h($u['name']); ?>">
        <aside class="card chat-threads-pane" aria-label="Conversation History">
            <button type="button" id="newChatBtn" class="btn btn-full small">+ New Chat</button>
            <div class="thread-list-label">Recent Conversations</div>
            <ul id="threadList" class="thread-list">
                <li class="hint">Loading conversations...</li>
            </ul>
        </aside>

        <section class="card chat-main-pane">
            <div class="agent-picker-bar" aria-label="Select Specialist Agent">
                <button type="button" class="agent-btn active" data-agent="">Auto (Router)</button>
                <button type="button" class="agent-btn" data-agent="academic">Academic</button>
                <button type="button" class="agent-btn" data-agent="finance">Finance</button>
                <button type="button" class="agent-btn" data-agent="campus">Campus Life</button>
                <button type="button" class="agent-btn" data-agent="study">Study</button>
                <small id="agentLabel" class="hint">Auto mode routes to the best specialist using your live portal data.</small>
            </div>

            <div id="chatBox" class="chat-box" role="log" aria-live="polite">
                <div class="bubble bot">
                    <span class="agent-badge">Academic Agent</span>
                    <span>Hello <?php echo h($u['name']); ?>! Ask me about your personal timetable, attendance standing, pending assignments, or fee due date.</span>
                </div>
            </div>

            <div class="chips" aria-label="Suggested prompts">
                <button type="button" class="chip" data-q="Give me my full status">My full briefing</button>
                <button type="button" class="chip" data-q="Aaj meri kaunsi classes hain?">Aaj meri classes? (Roman Urdu)</button>
                <button type="button" class="chip" data-q="Fee challan kab due hai?">Fee challan kab due hai?</button>
                <button type="button" class="chip" data-q="What is my attendance standing?">My attendance</button>
                <button type="button" class="chip" data-q="When are my assignments due?">Assignment deadlines</button>
            </div>

            <form id="chatForm" class="chat-form">
                <label class="sr-only" for="chatInput">Message Campus Copilot</label>
                <input id="chatInput" type="text" placeholder="Message Campus Copilot about your timetable, assignments, attendance, or fees..." autocomplete="off" required>
                <button type="submit" class="btn">Send &rarr;</button>
            </form>
        </section>
    </div>

    <script src="<?php echo file_exists(__DIR__ . '/assets/app.min.js') ? 'assets/app.min.js' : 'assets/app.js'; ?>" defer></script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
