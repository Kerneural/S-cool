import { inboxPanel } from './inbox-panel';
import { socialComposer } from './social-composer';
import { communitySettings } from './community-settings';
import './bootstrap';
import { conversationStream } from './conversation-stream';
import { invitationAcceptance } from './invitation-acceptance';
import { lessonProgress } from './lesson-progress';
import { feedDiscussionMetadata } from './feed-discussion-metadata';
import { notificationPreferences } from './notification-preferences';
import { accountSettings } from './account-settings';
import { liveListSearch } from './live-list-search';
import { landingReveal } from './landing-reveal';
import { courseOutline } from './course-outline';
import { mediaFrame } from './media-frame';
import { lessonAuthoring } from './lesson-authoring';
import { automatedWebinarPlayer } from './automated-webinar-player';
import { webinarSimulatedChat } from './webinar-simulated-chat';
import { webinarChatScriptBuilder } from './webinar-chat-script-builder';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('socialComposer', socialComposer);
    window.Alpine.data('inboxPanel', inboxPanel);
    window.Alpine.data('invitationAcceptance', invitationAcceptance);
    window.Alpine.data('lessonProgress', lessonProgress);
    window.Alpine.data('feedDiscussionMetadata', feedDiscussionMetadata);
    window.Alpine.data('notificationPreferences', notificationPreferences);
    window.Alpine.data('accountSettings', accountSettings);
    window.Alpine.data('liveListSearch', liveListSearch);
    window.Alpine.data('courseOutline', courseOutline);
    window.Alpine.data('mediaFrame', mediaFrame);
    window.Alpine.data('lessonAuthoring', lessonAuthoring);
    window.Alpine.data('conversationStream', conversationStream);
    window.Alpine.data('communitySettings', communitySettings);
    window.Alpine.data('automatedWebinarPlayer', automatedWebinarPlayer);
    window.Alpine.data('webinarSimulatedChat', webinarSimulatedChat);
    window.Alpine.data('webinarChatScriptBuilder', webinarChatScriptBuilder);
});

if (document.querySelector('[data-reveal]')) {
    const stopLandingReveal = landingReveal();
    window.addEventListener('pagehide', stopLandingReveal, { once: true });
}

function showSessionExpiredModal() {
    if (typeof document === 'undefined' || document.getElementById('scool-session-expired-modal')) {
        return;
    }

    const overlay = document.createElement('div');
    overlay.id = 'scool-session-expired-modal';
    overlay.setAttribute('role', 'alertdialog');
    overlay.setAttribute('aria-modal', 'true');
    overlay.setAttribute('aria-labelledby', 'scool-session-expired-title');
    overlay.className = 'fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-[1px]';

    const card = document.createElement('div');
    card.className = 'w-full max-w-md rounded-2xl border border-line bg-surface shadow-xl overflow-hidden';

    const header = document.createElement('div');
    header.className = 'flex items-center justify-end px-4 pt-3 pb-1';
    const closeIcon = document.createElement('button');
    closeIcon.type = 'button';
    closeIcon.setAttribute('aria-label', 'Đóng');
    closeIcon.className = 'inline-flex h-8 w-8 items-center justify-center rounded-lg text-muted hover:bg-slate-100 hover:text-ink transition';
    closeIcon.textContent = '✕';
    header.appendChild(closeIcon);

    const body = document.createElement('div');
    body.className = 'flex items-center gap-3.5 px-5 py-4 border-y border-line/70';

    const badge = document.createElement('div');
    badge.setAttribute('aria-hidden', 'true');
    badge.className = 'flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-700 font-bold text-lg';
    badge.textContent = '!';

    const title = document.createElement('p');
    title.id = 'scool-session-expired-title';
    title.className = 'text-sm font-medium text-ink leading-relaxed';
    title.textContent = 'Phiên làm việc đã hết hạn, vui lòng đăng nhập lại.';

    body.appendChild(badge);
    body.appendChild(title);

    const footer = document.createElement('div');
    footer.className = 'flex items-center justify-end px-5 py-3.5 bg-slate-50/60';

    const dismissBtn = document.createElement('button');
    dismissBtn.type = 'button';
    dismissBtn.className = 'inline-flex min-h-10 items-center justify-center gap-1.5 rounded-lg border border-rose-200 bg-surface px-4 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50 transition';
    dismissBtn.textContent = '✕ Đóng';

    let redirecting = false;
    const closeAndRedirect = () => {
        if (redirecting) {
            return;
        }
        redirecting = true;
        overlay.remove();
        window.setTimeout(() => {
            window.location.reload();
        }, 300);
    };

    closeIcon.addEventListener('click', closeAndRedirect);
    dismissBtn.addEventListener('click', closeAndRedirect);

    footer.appendChild(dismissBtn);

    card.appendChild(header);
    card.appendChild(body);
    card.appendChild(footer);
    overlay.appendChild(card);
    document.body.appendChild(overlay);
    dismissBtn.focus();
}

document.addEventListener('livewire:init', () => {
    window.Livewire.hook('commit', ({ component, fail }) => {
        fail(() => component.el.dispatchEvent(new CustomEvent('search-request-failed')));
    });

    window.Livewire.hook('request', ({ fail }) => {
        fail(({ status, preventDefault }) => {
            if (status === 419) {
                preventDefault();
                showSessionExpiredModal();
            }
        });
    });
});
