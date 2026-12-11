(() => {
    'use strict';
    const root = document.getElementById('support-console');
    if (!root) return;
    const api = root.dataset.api;
    const csrf = document.querySelector('meta[name="csrf-token"]');
    const queue = document.getElementById('support-queue');
    const message = document.getElementById('support-message');
    const detail = document.getElementById('support-detail');
    const statusFilter = document.getElementById('support-status');
    const search = document.getElementById('support-search');
    const pageLabel = document.getElementById('support-page-label');
    const pagination = document.getElementById('support-pagination');
    const assignee = document.getElementById('support-assignee');
    const notesList = document.getElementById('support-notes-list');
    const noteForm = document.getElementById('support-note-form');
    const noteBody = document.getElementById('support-note-body');
    const noteCount = document.getElementById('support-note-count');
    const messagesList = document.getElementById('support-messages-list');
    const replyForm = document.getElementById('support-reply-form');
    const replyBody = document.getElementById('support-reply-body');
    const replyCount = document.getElementById('support-reply-count');
    let language = 'en';
    let page = 1;
    let pages = 1;
    let currentCase = null;
    let agentsLoaded = false;

    const words = {
        en: {
            back:'Back to platform',signOut:'Sign out',eyebrow:'MCCARNEY · SERVICE OPERATIONS',title:'Support workspace',
            intro:'Handle customer service requests with least-privilege access and a clear audit trail.',secure:'MFA-protected session',
            queue:'Case queue',queueIntro:'Only submitted service requests are shown. Assessment answers, evidence and tenant documents are not available.',
            refresh:'Refresh',search:'Search',status:'Status',all:'All cases',new:'New',open:'Open',pending:'Pending customer',
            resolved:'Resolved',closed:'Closed',apply:'Apply',loading:'Loading cases…',previous:'Previous',next:'Next',
            caseDetail:'CASE DETAIL',request:'Submitted request',actions:'Case actions',
            actionsHint:'Changes are permission-checked and recorded in the audit log.',assignTo:'Assign to support agent',
            chooseAgent:'Choose an eligible agent',assign:'Assign case',assignmentHistory:'Assignment history',
            footnote:'This workspace is separate from platform administration. It does not provide account impersonation, password resets or general customer-content browsing.',
            case:'Case',organisation:'Organisation',requester:'Requester',type:'Request type',created:'Created',updated:'Updated',
            openCase:'Open case',noCases:'No cases found.',noAssignments:'No assignment history.',assigned:'Assigned to',
            assignSuccess:'Case assignment updated.',statusSuccess:'Case status updated.',forbidden:'You do not have permission to perform this action.',
            error:'The request could not be completed. Refresh and try again.',confirmAssign:'Assign this case to the selected support agent?',
            transition:'Change status to',noAgents:'No eligible support agents are available.',page:'Page',of:'of',
            statusNew:'Move to open',statusOpen:'Request customer response',statusResolved:'Resolve case',statusClosed:'Close case',
            statusReopen:'Reopen case',customerPending:'Pending customer',notAvailable:'Not available',
            internalNotes:'Internal notes',internalNotesHint:'Visible only to authorised support staff. Notes cannot be edited or deleted.',
            internalOnly:'INTERNAL ONLY',notesLoading:'Loading internal notes…',noNotes:'No internal notes yet.',
            addInternalNote:'Add an internal note',notePlaceholder:'Record an internal handover or support observation.',
            saveNote:'Add note',noteSuccess:'Internal note added.',noteError:'The note could not be saved. Refresh and try again.',
            conversation:'Customer conversation',conversationHint:'Visible to the customer and authorised support staff. Keep internal observations in the separate internal notes area.',customerVisible:'CUSTOMER VISIBLE',messagesLoading:'Loading conversation…',noMessages:'No messages yet.',replyToCustomer:'Reply to customer',replyPlaceholder:'Write a customer-visible reply.',sendReply:'Send reply',replySuccess:'Customer reply sent.',replyError:'The reply could not be sent. Check whether the case is closed.',customer:'Customer',supportTeam:'Support team'
        },
        de: {
            back:'Zur Plattform',signOut:'Abmelden',eyebrow:'MCCARNEY · SERVICE OPERATIONS',title:'Support-Arbeitsbereich',
            intro:'Kundenanfragen mit minimalen Berechtigungen und nachvollziehbarem Audit-Verlauf bearbeiten.',secure:'MFA-geschützte Sitzung',
            queue:'Anfragenübersicht',queueIntro:'Angezeigt werden ausschließlich eingereichte Serviceanfragen. Assessment-Antworten, Nachweise und Mandantendokumente sind nicht verfügbar.',
            refresh:'Aktualisieren',search:'Suche',status:'Status',all:'Alle Anfragen',new:'Neu',open:'Offen',pending:'Warten auf Kunden',
            resolved:'Gelöst',closed:'Geschlossen',apply:'Anwenden',loading:'Anfragen werden geladen…',previous:'Zurück',next:'Weiter',
            caseDetail:'ANFRAGEDETAILS',request:'Eingereichte Anfrage',actions:'Aktionen',
            actionsHint:'Änderungen werden serverseitig geprüft und im Audit-Protokoll erfasst.',assignTo:'Support-Mitarbeiter zuweisen',
            chooseAgent:'Berechtigten Mitarbeiter auswählen',assign:'Anfrage zuweisen',assignmentHistory:'Zuweisungsverlauf',
            footnote:'Dieser Arbeitsbereich ist von der Plattformadministration getrennt. Konto-Impersonation, Passwortzurücksetzungen und allgemeiner Zugriff auf Kundeninhalte sind nicht möglich.',
            case:'Anfrage',organisation:'Organisation',requester:'Anfragende Person',type:'Anfragetyp',created:'Erstellt',updated:'Aktualisiert',
            openCase:'Anfrage öffnen',noCases:'Keine Anfragen gefunden.',noAssignments:'Kein Zuweisungsverlauf.',assigned:'Zugewiesen an',
            assignSuccess:'Zuweisung aktualisiert.',statusSuccess:'Anfragestatus aktualisiert.',forbidden:'Sie sind nicht berechtigt, diese Aktion auszuführen.',
            error:'Die Anfrage konnte nicht abgeschlossen werden. Bitte aktualisieren Sie die Seite.',confirmAssign:'Diese Anfrage dem ausgewählten Support-Mitarbeiter zuweisen?',
            transition:'Status ändern zu',noAgents:'Keine berechtigten Support-Mitarbeiter verfügbar.',page:'Seite',of:'von',
            statusNew:'Auf offen setzen',statusOpen:'Kundenantwort anfordern',statusResolved:'Anfrage lösen',statusClosed:'Anfrage schließen',
            statusReopen:'Anfrage wieder öffnen',customerPending:'Warten auf Kunden',notAvailable:'Nicht verfügbar',
            internalNotes:'Interne Notizen',internalNotesHint:'Nur für berechtigte Support-Mitarbeiter sichtbar. Notizen können nicht bearbeitet oder gelöscht werden.',
            internalOnly:'NUR INTERN',notesLoading:'Interne Notizen werden geladen…',noNotes:'Noch keine internen Notizen.',
            addInternalNote:'Interne Notiz hinzufügen',notePlaceholder:'Interne Übergabe oder Support-Beobachtung dokumentieren.',
            saveNote:'Notiz hinzufügen',noteSuccess:'Interne Notiz hinzugefügt.',noteError:'Die Notiz konnte nicht gespeichert werden. Bitte erneut versuchen.',
            conversation:'Kundendialog',conversationHint:'Für Kunden und berechtigte Support-Mitarbeiter sichtbar. Interne Beobachtungen gehören in den separaten Bereich für interne Notizen.',customerVisible:'FÜR KUNDEN SICHTBAR',messagesLoading:'Nachrichten werden geladen…',noMessages:'Noch keine Nachrichten.',replyToCustomer:'Antwort an Kunden',replyPlaceholder:'Kunden sichtbare Antwort verfassen.',sendReply:'Antwort senden',replySuccess:'Antwort an Kunden gesendet.',replyError:'Die Antwort konnte nicht gesendet werden. Bitte prüfen, ob die Anfrage geschlossen ist.',customer:'Kunde',supportTeam:'Supportteam'
        }
    };
    const t = key => words[language][key] || key;
    const node = (tag, value, className) => {
        const item = document.createElement(tag);
        if (value !== undefined && value !== null) item.textContent = String(value);
        if (className) item.className = className;
        return item;
    };
    const showMessage = (value, kind = 'info') => {
        message.hidden = false; message.dataset.kind = kind; message.textContent = value;
    };
    const clearMessage = () => { message.hidden = true; message.textContent = ''; };
    const request = async (path, options = {}) => {
        const response = await fetch(api + path, {
            credentials:'same-origin',
            headers:{ Accept:'application/json', ...(options.headers || {}) },
            ...options
        });
        if (response.status === 403) throw new Error('forbidden');
        if (!response.ok) throw new Error('request');
        return response.json();
    };
    const mutate = async (path, values) => {
        const body = new URLSearchParams({ ...values, csrf_test_name:csrf.content });
        return request(path, {
            method:'POST',
            headers:{ 'Content-Type':'application/x-www-form-urlencoded', 'X-CSRF-TOKEN':csrf.content },
            body
        });
    };
    const statusLabel = status => t(status === 'pending_customer' ? 'pending' : status);
    const renderQueue = data => {
        const table = node('table', undefined, 'support-table');
        const head = node('thead');
        const hr = node('tr');
        [t('case'),t('organisation'),t('requester'),t('type'),t('status'),t('created'),t('actions')].forEach(label => hr.appendChild(node('th',label)));
        head.appendChild(hr);
        const body = node('tbody');
        (data.items || []).forEach(item => {
            const row = node('tr');
            const id = node('td'); id.append(node('strong','#'+item.id),node('small',item.requester_email)); row.appendChild(id);
            row.appendChild(node('td',item.organisation_name));
            row.appendChild(node('td',item.requester_name));
            row.appendChild(node('td',item.service_type));
            row.appendChild(node('td',statusLabel(item.request_status)));
            row.appendChild(node('td',item.created_at));
            const action = node('td');
            const button = node('button',t('openCase')); button.type='button';
            button.addEventListener('click',() => openCase(Number(item.id)));
            action.appendChild(button); row.appendChild(action);
            body.appendChild(row);
        });
        table.append(head,body);
        queue.replaceChildren(table);
        if (!(data.items || []).length) queue.appendChild(node('p',t('noCases'),'support-empty'));
        pages = Math.max(1,Math.ceil((data.total || 0)/(data.per_page || 25)));
        pagination.hidden = false;
        pageLabel.textContent = t('page')+' '+page+' '+t('of')+' '+pages+' · '+(data.total || 0);
        document.getElementById('support-prev').disabled = page <= 1;
        document.getElementById('support-next').disabled = page >= pages;
    };
    const loadQueue = async () => {
        clearMessage(); queue.replaceChildren(node('p',t('loading'),'support-loading'));
        try {
            const params = new URLSearchParams({page:String(page),per_page:'25',status:statusFilter.value,q:search.value.trim()});
            renderQueue(await request('/cases?'+params.toString()));
        } catch (error) {
            queue.replaceChildren();
            pagination.hidden = true;
            showMessage(error.message === 'forbidden' ? t('forbidden') : t('error'),'error');
        }
    };
    const loadAgents = async () => {
        if (agentsLoaded) {
            replyForm.hidden = currentCase.request_status === 'closed';
            return;
        }
        try {
            const data = await request('/agents');
            assignee.replaceChildren(new Option(t('chooseAgent'),''));
            (data.items || []).forEach(agent => assignee.appendChild(new Option(agent.display_name+' · '+agent.email,agent.id)));
            if (!(data.items || []).length) assignee.appendChild(new Option(t('noAgents'),''));
            agentsLoaded = true;
            document.querySelector('.support-assign').hidden = false;
            noteForm.hidden = false;
            replyForm.hidden = currentCase.request_status === 'closed';
        } catch (error) {
            document.querySelector('.support-assign').hidden = true;
            noteForm.hidden = true;
            replyForm.hidden = true;
            if (error.message !== 'forbidden') throw error;
        }
    };
    const renderHistory = assignments => {
        const target = document.getElementById('support-assignment-history');
        if (!assignments.length) { target.replaceChildren(node('p',t('noAssignments'),'support-hint')); return; }
        const table = node('table',undefined,'support-table');
        const head = node('thead'), hr = node('tr');
        [t('assigned'),t('created'),t('status')].forEach(label => hr.appendChild(node('th',label)));
        head.appendChild(hr);
        const body = node('tbody');
        assignments.forEach(item => {
            const row = node('tr');
            row.appendChild(node('td',item.assigned_to_name+' (#'+item.assigned_to_user_id+')'));
            row.appendChild(node('td',item.assigned_at));
            row.appendChild(node('td',item.unassigned_at || t('open')));
            body.appendChild(row);
        });
        table.append(head,body); target.replaceChildren(table);
    };

    const loadMessages = async caseId => {
        messagesList.replaceChildren(node('p',t('messagesLoading'),'support-hint'));
        try {
            const data = await request('/cases/'+caseId+'/messages');
            const items = data.items || [];
            if (!items.length) {
                messagesList.replaceChildren(node('p',t('noMessages'),'support-hint'));
                return;
            }
            const timeline = node('ol',undefined,'support-note-timeline');
            items.forEach(item => {
                const entry = node('li',undefined,'support-note-entry');
                const meta = node('div',undefined,'support-note-meta');
                meta.append(node('strong',item.author_name || t('notAvailable')),node('span',item.author_type === 'support' ? t('supportTeam') : t('customer')),node('time',item.created_at || ''));
                entry.append(meta,node('p',item.body,'support-note-body'));
                timeline.appendChild(entry);
            });
            messagesList.replaceChildren(timeline);
        } catch (error) {
            messagesList.replaceChildren(node('p',error.message === 'forbidden' ? t('forbidden') : t('error'),'support-hint'));
        }
    };
    replyBody.addEventListener('input',() => {
        replyCount.textContent = replyBody.value.length+' / 4000';
    });
    replyForm.addEventListener('submit',async event => {
        event.preventDefault();
        if (!currentCase || !replyBody.value.trim()) return;
        const submit = replyForm.querySelector('button[type="submit"]');
        submit.disabled = true;
        try {
            await mutate('/cases/'+currentCase.id+'/messages',{body:replyBody.value});
            replyBody.value = '';
            replyCount.textContent = '0 / 4000';
            showMessage(t('replySuccess'));
            await openCase(currentCase.id);
            await loadQueue();
        } catch (error) {
            showMessage(error.message === 'forbidden' ? t('forbidden') : t('replyError'),'error');
        } finally {
            submit.disabled = false;
        }
    });
    const loadNotes = async caseId => {
        notesList.replaceChildren(node('p',t('notesLoading'),'support-hint'));
        try {
            const data = await request('/cases/'+caseId+'/notes');
            const items = data.items || [];
            if (!items.length) {
                notesList.replaceChildren(node('p',t('noNotes'),'support-hint'));
                return;
            }
            const timeline = node('ol',undefined,'support-note-timeline');
            items.forEach(item => {
                const entry = node('li',undefined,'support-note-entry');
                const meta = node('div',undefined,'support-note-meta');
                meta.append(node('strong',item.author_name || t('notAvailable')),node('time',item.created_at || ''));
                entry.append(meta,node('p',item.body,'support-note-body'));
                timeline.appendChild(entry);
            });
            notesList.replaceChildren(timeline);
        } catch (error) {
            notesList.replaceChildren(node('p',error.message === 'forbidden' ? t('forbidden') : t('error'),'support-hint'));
        }
    };
    noteBody.addEventListener('input',() => {
        noteCount.textContent = noteBody.value.length+' / 4000';
    });
    noteForm.addEventListener('submit',async event => {
        event.preventDefault();
        if (!currentCase || !noteBody.value.trim()) return;
        const submit = noteForm.querySelector('button[type="submit"]');
        submit.disabled = true;
        try {
            await mutate('/cases/'+currentCase.id+'/notes',{body:noteBody.value});
            noteBody.value = '';
            noteCount.textContent = '0 / 4000';
            showMessage(t('noteSuccess'));
            await loadNotes(currentCase.id);
        } catch (error) {
            showMessage(error.message === 'forbidden' ? t('forbidden') : t('noteError'),'error');
        } finally {
            submit.disabled = false;
        }
    });
    const availableTransitions = {
        new:['open'], open:['pending_customer','resolved'],
        pending_customer:['open','resolved'], resolved:['open','closed'], closed:[]
    };
    const renderActions = current => {
        const target = document.getElementById('support-status-actions');
        target.replaceChildren();
        (availableTransitions[current] || []).forEach(next => {
            const labels = {open:'statusNew',pending_customer:'statusOpen',resolved:'statusResolved',closed:'statusClosed'};
            const button = node('button',t(labels[next]),'support-button secondary');
            button.type='button';
            button.addEventListener('click',async () => {
                if (!window.confirm(t('transition')+' '+statusLabel(next)+'?')) return;
                try {
                    await mutate('/cases/'+currentCase.id+'/status',{status:next});
                    showMessage(t('statusSuccess'));
                    await openCase(currentCase.id);
                    await loadQueue();
                } catch (error) { showMessage(error.message === 'forbidden' ? t('forbidden') : t('error'),'error'); }
            });
            target.appendChild(button);
        });
    };
    const openCase = async id => {
        clearMessage();
        try {
            const item = await request('/cases/'+id);
            currentCase = item;
            detail.hidden = false;
            document.getElementById('support-case-title').textContent = t('case')+' #'+item.id+' · '+item.organisation_name;
            document.getElementById('support-case-meta').textContent = item.requester_name+' · '+item.requester_email;
            document.getElementById('support-case-status').textContent = statusLabel(item.request_status);
            document.getElementById('support-case-description').textContent = item.description || t('notAvailable');
            const facts = document.getElementById('support-case-facts');
            facts.replaceChildren();
            [[t('type'),item.service_type],[t('created'),item.created_at],[t('updated'),item.updated_at]].forEach(([label,value]) => {
                facts.append(node('dt',label),node('dd',value || '—'));
            });
            renderHistory(item.assignments || []);
            renderActions(item.request_status);
            await loadMessages(item.id);
            await loadNotes(item.id);
            await loadAgents();
        } catch (error) {
            detail.hidden = true;
            showMessage(error.message === 'forbidden' ? t('forbidden') : t('error'),'error');
        }
    };
    document.getElementById('support-assign-button').addEventListener('click',async () => {
        if (!currentCase || !assignee.value) return;
        if (!window.confirm(t('confirmAssign'))) return;
        try {
            await mutate('/cases/'+currentCase.id+'/assign',{assignee_user_id:assignee.value});
            showMessage(t('assignSuccess'));
            await openCase(currentCase.id);
        } catch (error) { showMessage(error.message === 'forbidden' ? t('forbidden') : t('error'),'error'); }
    });
    document.getElementById('support-refresh').addEventListener('click',loadQueue);
    document.getElementById('support-apply').addEventListener('click',() => {page=1;loadQueue();});
    search.addEventListener('keydown',event => {if(event.key==='Enter'){page=1;loadQueue();}});
    document.getElementById('support-prev').addEventListener('click',()=>{if(page>1){page--;loadQueue();}});
    document.getElementById('support-next').addEventListener('click',()=>{if(page<pages){page++;loadQueue();}});
    document.getElementById('support-language').addEventListener('change',event => {
        language=event.target.value;
        document.querySelectorAll('[data-i18n]').forEach(item => {const key=item.dataset.i18n;if(words[language][key])item.textContent=words[language][key];});
        agentsLoaded=false;
        noteBody.placeholder = t('notePlaceholder');
        replyBody.placeholder = t('replyPlaceholder');
        if(currentCase) openCase(currentCase.id);
        loadQueue();
    });
    loadQueue();
})();
