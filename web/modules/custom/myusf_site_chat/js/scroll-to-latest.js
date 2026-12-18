/**
 * @file
 * Keeps the start of the latest exchange in view when a reply arrives.
 *
 * Deep Chat scrolls to the bottom of the conversation whenever a message is
 * added, which hides the beginning of a long reply. Whenever the message list
 * changes this scrolls back so the visitor's latest question sits at the top
 * of the chat, with the reply starting right below it.
 */
((Drupal, once) => {
  'use strict';

  const scrollToLatestQuestion = (deepChat) => {
    const root = deepChat.shadowRoot;
    const messages = root && root.getElementById('messages');
    if (!messages) {
      return;
    }

    const questions = messages.querySelectorAll('.user-message-text');
    const question = questions[questions.length - 1];
    if (!question) {
      return;
    }

    const row = question.closest('.outer-message-container') || question;
    const offset = row.getBoundingClientRect().top - messages.getBoundingClientRect().top;
    messages.scrollTop += offset;
  };

  Drupal.behaviors.myusfSiteChatScroll = {
    attach(context) {
      once('myusf-site-chat-scroll', '.myusf-site-chat deep-chat', context).forEach((deepChat) => {
        customElements.whenDefined('deep-chat').then(() => {
          if (!deepChat.shadowRoot) {
            return;
          }

          let scheduled = false;
          const observer = new MutationObserver((mutations) => {
            const inMessages = mutations.some((mutation) => {
              const target = mutation.target;
              return target.id === 'messages' || (target.closest && target.closest('#messages'));
            });
            if (!inMessages || scheduled) {
              return;
            }

            // Deep Chat's own scroll to the bottom runs after the message is
            // inserted, some of it deferred, so wait for it before
            // repositioning.
            scheduled = true;
            setTimeout(() => {
              scrollToLatestQuestion(deepChat);
              requestAnimationFrame(() => {
                scrollToLatestQuestion(deepChat);
                scheduled = false;
              });
            }, 0);
          });

          // The shadow root outlives re-renders of the chat, the message list
          // inside it does not, so the root is what gets observed.
          observer.observe(deepChat.shadowRoot, { childList: true, subtree: true });
        });
      });
    },
  };
})(Drupal, once);
