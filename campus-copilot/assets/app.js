// Campus Copilot — assets/app.js (Phase 3 ChatGPT-Style Client)
// Manages persistent conversation threads, CSRF headers, and specialist agent badges.
(function () {
    var app = document.getElementById('chatApp');
    if (!app) return;

    var csrf = app.getAttribute('data-csrf') || '';
    var userName = app.getAttribute('data-user-name') || 'Student';
    var chatBox = document.getElementById('chatBox');
    var threadList = document.getElementById('threadList');
    var newChatBtn = document.getElementById('newChatBtn');
    var form = document.getElementById('chatForm');
    var input = document.getElementById('chatInput');
    var agentLabel = document.getElementById('agentLabel');

    var selectedAgent = '';
    var currentThreadId = 0;

    var agentNames = {
        'academic': 'Academic Agent',
        'finance': 'Finance Agent',
        'campus': 'Campus Life Agent',
        'study': 'Study Agent',
        'router': 'Router'
    };

    var agentBtns = document.querySelectorAll('.agent-btn');
    agentBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            agentBtns.forEach(function (b) { b.classList.remove('active'); });
            btn.classList.add('active');
            selectedAgent = btn.getAttribute('data-agent') || '';
            if (agentLabel) {
                agentLabel.textContent = selectedAgent
                    ? 'Pinned to ' + agentNames[selectedAgent] + '.'
                    : 'Auto mode routes to the best specialist using your live portal data.';
            }
        });
    });

    function addBubble(text, who, agent) {
        var div = document.createElement('div');
        div.className = 'bubble ' + who;
        if (who === 'bot' && agent && agentNames[agent]) {
            var badge = document.createElement('span');
            badge.className = 'agent-badge';
            badge.textContent = agentNames[agent];
            div.appendChild(badge);
        }
        var body = document.createElement('span');
        body.textContent = text;
        div.appendChild(body);
        chatBox.appendChild(div);
        chatBox.scrollTop = chatBox.scrollHeight;
        return div;
    }

    function resetWelcome() {
        chatBox.innerHTML = '';
        addBubble('Hello ' + userName + '! Ask me about your personal timetable, attendance standing, pending assignments, or fee due date.', 'bot', 'academic');
    }

    function loadThreads() {
        fetch('api/chat.php?action=threads')
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (data) {
                if (!data || !Array.isArray(data.threads)) return;
                threadList.innerHTML = '';
                if (data.threads.length === 0) {
                    var empty = document.createElement('li');
                    empty.className = 'hint';
                    empty.textContent = 'No saved conversations yet.';
                    threadList.appendChild(empty);
                    return;
                }
                data.threads.forEach(function (t) {
                    var li = document.createElement('li');
                    li.className = 'thread-item' + (parseInt(t.id, 10) === currentThreadId ? ' active' : '');

                    var openBtn = document.createElement('button');
                    openBtn.type = 'button';
                    openBtn.className = 'thread-open-btn';
                    openBtn.textContent = t.title;
                    openBtn.addEventListener('click', function () { openThread(parseInt(t.id, 10)); });

                    var delBtn = document.createElement('button');
                    delBtn.type = 'button';
                    delBtn.className = 'thread-del-btn';
                    delBtn.setAttribute('aria-label', 'Delete conversation');
                    delBtn.textContent = '×';
                    delBtn.addEventListener('click', function (e) {
                        e.stopPropagation();
                        deleteThread(parseInt(t.id, 10));
                    });

                    li.appendChild(openBtn);
                    li.appendChild(delBtn);
                    threadList.appendChild(li);
                });
            })
            .catch(function () {});
    }

    function openThread(tid) {
        currentThreadId = tid;
        fetch('api/chat.php?action=messages&thread_id=' + encodeURIComponent(tid))
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (data) {
                if (!data || !Array.isArray(data.messages)) return;
                chatBox.innerHTML = '';
                data.messages.forEach(function (m) {
                    addBubble(m.content, m.role === 'user' ? 'user' : 'bot', m.agent || 'academic');
                });
                loadThreads();
            })
            .catch(function () {});
    }

    function deleteThread(tid) {
        fetch('api/chat.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
            body: JSON.stringify({ action: 'delete_thread', thread_id: tid })
        })
        .then(function () {
            if (currentThreadId === tid) {
                currentThreadId = 0;
                resetWelcome();
            }
            loadThreads();
        })
        .catch(function () {});
    }

    function sendMessage(text) {
        if (!text) return;
        addBubble(text, 'user', null);
        var typing = addBubble('Thinking...', 'bot', null);
        typing.classList.add('typing');

        fetch('api/chat.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
            body: JSON.stringify({ action: 'send', message: text, agent: selectedAgent, thread_id: currentThreadId })
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            typing.remove();
            if (data.thread_id) {
                currentThreadId = parseInt(data.thread_id, 10);
            }
            addBubble(data.reply || data.error || 'No response received.', 'bot', data.agent || 'academic');
            loadThreads();
        })
        .catch(function () {
            typing.remove();
            addBubble('Unable to reach the server. Please verify Apache and MySQL are running in XAMPP.', 'bot', 'router');
        });
    }

    if (newChatBtn) {
        newChatBtn.addEventListener('click', function () {
            currentThreadId = 0;
            resetWelcome();
            loadThreads();
            if (input) input.focus();
        });
    }

    if (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var text = input.value.trim();
            if (!text) return;
            input.value = '';
            sendMessage(text);
        });
    }

    document.querySelectorAll('.chip').forEach(function (chip) {
        chip.addEventListener('click', function () {
            sendMessage(chip.getAttribute('data-q'));
        });
    });

    loadThreads();
})();
