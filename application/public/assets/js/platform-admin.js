(() => {
    'use strict';
    const root = document.getElementById('admin-console');
    if (!root) return;

    const api = root.dataset.api;
    const tokenMeta = document.querySelector('meta[name="csrf-token"]');
    const content = document.getElementById('admin-content');
    const message = document.getElementById('admin-message');
    const pagination = document.getElementById('admin-pagination');
    const roleWorkbench = document.getElementById('role-workbench');
    const searchInput = document.getElementById('search-input');
    const statusFilter = document.getElementById('status-filter');
    const pageLabel = document.getElementById('page-label');
    let section = 'users';
    let page = 1;
    let totalPages = 1;
    let selectedUser = null;
    let roles = [];
    let language = 'en';

    const copy = {
        en: {
            back:'Back to platform', signOut:'Sign out', eyebrow:'MCCARNEY · CONTROL PLANE',
            title:'Platform administration', intro:'Manage platform accounts, workspaces, privileged roles and audit events.',
            secure:'MFA-protected session', users:'Users', organisations:'Organisations', roles:'Platform roles',
            audit:'Audit events', usersDescription:'Platform account directory. No customer assessment content is available here.',
            organisationsDescription:'Workspace directory and active membership totals. No workspace content is exposed.',
            rolesDescription:'Platform-scoped roles and current assignment counts.', auditDescription:'Read-only audit event index. Event metadata and network identifiers are not exposed.',
            refresh:'Refresh', search:'Search', status:'Status', allStatuses:'All active records', active:'Active',
            pending:'Pending', suspended:'Suspended', deleted:'Deleted', apply:'Apply', loading:'Loading protected directory…',
            previous:'Previous', next:'Next', footnote:'Access is permission-checked on every request. This console does not provide general tenant-content browsing. Audit events are read-only here and are not represented as tamper-proof.',
            email:'Email', account:'Account', created:'Created', mfa:'MFA', actions:'Actions', name:'Name',
            type:'Type', members:'Active members', role:'Role', assignments:'Active assignments', event:'Event',
            subject:'Subject', actor:'Actor', occurred:'Occurred', manageRoles:'Manage roles', enrolled:'Enrolled',
            notEnrolled:'Not enrolled', roleHistory:'Role assignment history', assignRole:'Assign role',
            chooseRole:'Choose a role', assign:'Assign', revoke:'Revoke', noAssignments:'No role assignments found.',
            selectUser:'Select a user to review platform role assignments.', noRecords:'No records found.',
            page:'Page', of:'of', forbidden:'You do not have permission to view this section.',
            loadError:'The request could not be completed. Please refresh and try again.',
            roleGrantHint:'The recipient must already have MFA enrolled. A successful role change revokes their existing sessions.',
            confirmRevoke:'Revoke this platform role from the selected account?', confirmAssign:'Assign this platform role? The user will need to sign in again.',
            roleChanged:'Role updated. Reloading with a fresh security token…', userId:'User ID', statusLabel:'Status'
        },
        de: {
            back:'Zur Plattform', signOut:'Abmelden', eyebrow:'MCCARNEY · CONTROL PLANE',
            title:'Plattformadministration', intro:'Plattformkonten, Arbeitsbereiche, privilegierte Rollen und Audit-Ereignisse verwalten.',
            secure:'MFA-geschützte Sitzung', users:'Benutzer', organisations:'Organisationen', roles:'Plattformrollen',
            audit:'Audit-Ereignisse', usersDescription:'Verzeichnis der Plattformkonten. Inhalte aus Kunden-Assessments sind hier nicht verfügbar.',
            organisationsDescription:'Arbeitsbereichsverzeichnis mit aktiven Mitgliedschaften. Arbeitsbereichsinhalte werden nicht angezeigt.',
            rolesDescription:'Plattformweite Rollen und aktuelle Zuweisungen.', auditDescription:'Schreibgeschütztes Audit-Verzeichnis. Ereignismetadaten und Netzwerkkennungen werden nicht angezeigt.',
            refresh:'Aktualisieren', search:'Suche', status:'Status', allStatuses:'Alle aktiven Einträge', active:'Aktiv',
            pending:'Ausstehend', suspended:'Gesperrt', deleted:'Gelöscht', apply:'Anwenden', loading:'Geschütztes Verzeichnis wird geladen…',
            previous:'Zurück', next:'Weiter', footnote:'Jede Anfrage wird serverseitig auf Berechtigungen geprüft. Dieses Portal bietet keinen allgemeinen Zugriff auf Mandanteninhalte. Audit-Ereignisse sind hier schreibgeschützt und nicht als manipulationssicher ausgewiesen.',
            email:'E-Mail', account:'Konto', created:'Erstellt', mfa:'MFA', actions:'Aktionen', name:'Name',
            type:'Typ', members:'Aktive Mitglieder', role:'Rolle', assignments:'Aktive Zuweisungen', event:'Ereignis',
            subject:'Betreff', actor:'Ausgeführt von', occurred:'Zeitpunkt', manageRoles:'Rollen verwalten', enrolled:'Aktiviert',
            notEnrolled:'Nicht aktiviert', roleHistory:'Verlauf der Rollenzuweisungen', assignRole:'Rolle zuweisen',
            chooseRole:'Rolle auswählen', assign:'Zuweisen', revoke:'Entziehen', noAssignments:'Keine Rollenzuweisungen gefunden.',
            selectUser:'Wählen Sie einen Benutzer, um Plattformrollen zu prüfen.', noRecords:'Keine Einträge gefunden.',
            page:'Seite', of:'von', forbidden:'Sie haben keine Berechtigung für diesen Bereich.',
            loadError:'Die Anfrage konnte nicht abgeschlossen werden. Bitte aktualisieren Sie die Seite.',
            roleGrantHint:'Der Empfänger muss MFA bereits aktiviert haben. Bei einer Rollenänderung werden bestehende Sitzungen widerrufen.',
            confirmRevoke:'Diese Plattformrolle dem ausgewählten Konto entziehen?', confirmAssign:'Diese Plattformrolle zuweisen? Der Benutzer muss sich erneut anmelden.',
            roleChanged:'Rolle aktualisiert. Die Seite wird mit einem neuen Sicherheitstoken geladen…', userId:'Benutzer-ID', statusLabel:'Status'
        }
    };
    const t = key => copy[language][key] || key;
    const el = (tag, text, className) => {
        const node = document.createElement(tag);
        if (text !== undefined && text !== null) node.textContent = String(text);
        if (className) node.className = className;
        return node;
    };
    const cell = (row, value) => row.appendChild(el('td', value));
    const showMessage = (text, kind = 'info') => {
        message.hidden = false;
        message.dataset.kind = kind;
        message.textContent = text;
    };
    const clearMessage = () => { message.hidden = true; message.textContent = ''; };
    const table = (headers, rows) => {
        const wrapper = el('div');
        const tableNode = el('table', undefined, 'admin-table');
        const head = el('thead');
        const headerRow = el('tr');
        headers.forEach(label => headerRow.appendChild(el('th', label)));
        head.appendChild(headerRow);
        const body = el('tbody');
        rows.forEach(row => body.appendChild(row));
        tableNode.append(head, body);
        wrapper.appendChild(tableNode);
        if (!rows.length) wrapper.appendChild(el('p', t('noRecords'), 'admin-empty'));
        return wrapper;
    };
    const request = async (path, options = {}) => {
        const response = await fetch(api + path, {
            credentials: 'same-origin',
            headers: { 'Accept':'application/json', ...(options.headers || {}) },
            ...options
        });
        if (response.status === 403) throw new Error('forbidden');
        if (!response.ok) throw new Error('request');
        return response.json();
    };
    const setSection = next => {
        section = next;
        page = 1;
        selectedUser = null;
        roleWorkbench.hidden = true;
        document.querySelectorAll('[data-section]').forEach(button => button.classList.toggle('is-active', button.dataset.section === section));
        const titles = { users:t('users'), organisations:t('organisations'), roles:t('roles'), audit:t('audit') };
        const descriptions = { users:t('usersDescription'), organisations:t('organisationsDescription'), roles:t('rolesDescription'), audit:t('auditDescription') };
        document.getElementById('section-title').textContent = titles[section];
        document.getElementById('section-description').textContent = descriptions[section];
        const filters = section === 'users' || section === 'organisations';
        document.getElementById('filters').hidden = !filters;
        load();
    };
    const renderUsers = data => {
        const rows = data.items.map(user => {
            const row = el('tr');
            const identity = el('td');
            identity.append(el('strong', user.display_name || user.email), el('small', '#' + user.id + ' · ' + user.email));
            row.appendChild(identity);
            cell(row, user.account_status);
            cell(row, user.mfa_enrolled ? t('enrolled') : t('notEnrolled'));
            cell(row, user.created_at || '—');
            const action = el('td');
            const button = el('button', t('manageRoles'));
            button.type = 'button';
            button.addEventListener('click', () => openRoleWorkbench(user));
            action.appendChild(button);
            row.appendChild(action);
            return row;
        });
        content.replaceChildren(table([t('account'), t('statusLabel'), t('mfa'), t('created'), t('actions')], rows));
    };
    const renderOrganisations = data => {
        const rows = data.items.map(org => {
            const row = el('tr');
            const name = el('td');
            name.append(el('strong', org.display_name || org.legal_name), el('small', '#' + org.id + ' · ' + (org.legal_name || '')));
            row.appendChild(name);
            cell(row, org.organisation_type);
            cell(row, org.organisation_status);
            cell(row, org.active_members);
            cell(row, org.created_at || '—');
            return row;
        });
        content.replaceChildren(table([t('name'), t('type'), t('statusLabel'), t('members'), t('created')], rows));
    };
    const renderRoles = data => {
        roles = data.items || [];
        const rows = roles.map(role => {
            const row = el('tr');
            const name = el('td');
            name.append(el('strong', role.name || role.role_key), el('small', role.role_key));
            row.appendChild(name);
            cell(row, role.description || '—');
            cell(row, role.active_assignments);
            return row;
        });
        content.replaceChildren(table([t('role'), t('account'), t('assignments')], rows));
    };
    const renderAudit = data => {
        const rows = data.items.map(item => {
            const row = el('tr');
            cell(row, item.event_key);
            cell(row, item.subject_type + ' · ' + item.subject_id);
            cell(row, item.actor_display_name || (item.actor_user_id ? '#' + item.actor_user_id : '—'));
            cell(row, item.occurred_at);
            return row;
        });
        content.replaceChildren(table([t('event'), t('subject'), t('actor'), t('occurred')], rows));
    };
    const updatePagination = data => {
        totalPages = Math.max(1, Math.ceil((data.total || 0) / (data.per_page || 25)));
        pagination.hidden = !['users','organisations','audit'].includes(section);
        pageLabel.textContent = t('page') + ' ' + page + ' ' + t('of') + ' ' + totalPages + ' · ' + (data.total || 0);
        document.getElementById('previous-page').disabled = page <= 1;
        document.getElementById('next-page').disabled = page >= totalPages;
    };
    const load = async () => {
        clearMessage();
        content.replaceChildren(el('p', t('loading'), 'admin-loading'));
        try {
            let path = '';
            if (section === 'users' || section === 'organisations') {
                const params = new URLSearchParams({ page:String(page), per_page:'25', q:searchInput.value.trim(), status:statusFilter.value });
                path = '/' + section + '?' + params.toString();
            } else if (section === 'roles') {
                const data = await request('/roles');
                renderRoles(data);
                pagination.hidden = true;
                return;
            } else {
                const params = new URLSearchParams({ page:String(page), per_page:'50' });
                path = '/audit?' + params.toString();
            }
            const data = await request(path);
            if (section === 'users') renderUsers(data);
            else if (section === 'organisations') renderOrganisations(data);
            else renderAudit(data);
            updatePagination(data);
        } catch (error) {
            content.replaceChildren();
            pagination.hidden = true;
            showMessage(error.message === 'forbidden' ? t('forbidden') : t('loadError'), 'error');
        }
    };
    const openRoleWorkbench = async user => {
        selectedUser = user;
        roleWorkbench.hidden = false;
        roleWorkbench.replaceChildren(el('h3', t('roleHistory') + ' · ' + (user.display_name || user.email)));
        roleWorkbench.appendChild(el('p', t('roleGrantHint')));
        try {
            const [assignmentData, roleData] = await Promise.all([
                request('/roles/assignments?user_id=' + encodeURIComponent(user.id)),
                request('/roles')
            ]);
            roles = roleData.items || [];
            const historyRows = assignmentData.items.map(item => {
                const row = el('tr');
                cell(row, item.role_name || item.role_key);
                cell(row, item.assigned_at);
                cell(row, item.revoked_at || t('active'));
                const action = el('td');
                if (!item.revoked_at) {
                    const revoke = el('button', t('revoke'), 'danger');
                    revoke.type = 'button';
                    revoke.addEventListener('click', () => mutateRole('revoke', user.id, item.role_id));
                    action.appendChild(revoke);
                } else action.textContent = '—';
                row.appendChild(action);
                return row;
            });
            roleWorkbench.appendChild(table([t('role'), t('created'), t('statusLabel'), t('actions')], historyRows));
            const form = el('div', undefined, 'role-actions');
            const label = el('label', t('assignRole'));
            const select = el('select');
            select.appendChild(new Option(t('chooseRole'), ''));
            roles.forEach(role => select.appendChild(new Option(role.name || role.role_key, role.id)));
            label.appendChild(select);
            const assign = el('button', t('assign'));
            assign.type = 'button';
            assign.addEventListener('click', () => {
                if (select.value) mutateRole('assign', user.id, Number(select.value));
            });
            form.append(label, assign);
            roleWorkbench.appendChild(form);
        } catch (error) {
            roleWorkbench.appendChild(el('p', error.message === 'forbidden' ? t('forbidden') : t('loadError')));
        }
    };
    const mutateRole = async (action, userId, roleId) => {
        const confirmText = action === 'assign' ? t('confirmAssign') : t('confirmRevoke');
        if (!window.confirm(confirmText)) return;
        const body = new URLSearchParams({ user_id:String(userId), role_id:String(roleId), csrf_test_name:tokenMeta.content });
        try {
            const response = await fetch(api + '/roles/' + action, {
                method:'POST', credentials:'same-origin',
                headers:{ 'Accept':'application/json', 'Content-Type':'application/x-www-form-urlencoded', 'X-CSRF-TOKEN':tokenMeta.content },
                body
            });
            if (!response.ok) throw new Error(response.status === 403 ? 'forbidden' : 'request');
            showMessage(t('roleChanged'));
            window.location.reload();
        } catch (error) {
            showMessage(error.message === 'forbidden' ? t('forbidden') : t('loadError'), 'error');
        }
    };

    document.querySelectorAll('[data-section]').forEach(button => button.addEventListener('click', () => setSection(button.dataset.section)));
    document.getElementById('refresh-button').addEventListener('click', load);
    document.getElementById('search-button').addEventListener('click', () => { page = 1; load(); });
    searchInput.addEventListener('keydown', event => { if (event.key === 'Enter') { page = 1; load(); } });
    document.getElementById('previous-page').addEventListener('click', () => { if (page > 1) { page--; load(); } });
    document.getElementById('next-page').addEventListener('click', () => { if (page < totalPages) { page++; load(); } });
    document.getElementById('admin-language').addEventListener('change', event => {
        language = event.target.value;
        document.querySelectorAll('[data-i18n]').forEach(node => {
            const key = node.dataset.i18n;
            if (copy[language][key]) node.textContent = copy[language][key];
        });
        setSection(section);
    });
    setSection('users');
})();
