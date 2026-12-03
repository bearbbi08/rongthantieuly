'use strict';

document.documentElement.classList.add('js');

const compactMenu = window.matchMedia('(max-width: 900px)');

for (const button of document.querySelectorAll('[data-menu]')) {
    const menu = document.getElementById(button.dataset.menu);
    const fold = menu?.closest('.menu-fold');
    if (!fold) continue;

    const syncMenu = () => {
        menu.inert = compactMenu.matches && !fold.classList.contains('is-open');
    };
    const setOpen = (open) => {
        fold.classList.toggle('is-open', open);
        button.setAttribute('aria-expanded', String(open));
        syncMenu();
    };

    syncMenu();
    compactMenu.addEventListener('change', syncMenu);
    button.addEventListener('click', () => {
        setOpen(!fold.classList.contains('is-open'));
    });
    button.parentElement.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && compactMenu.matches && fold.classList.contains('is-open')) {
            event.preventDefault();
            setOpen(false);
            button.focus();
        }
    });
}

for (const form of document.querySelectorAll('form[data-confirm]')) {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
}

const rewards = document.querySelector('[data-rewards]');
const template = document.getElementById('reward-template');
const addReward = document.querySelector('[data-add-reward]');

if (rewards && template && addReward) {
    let nextIndex = 1;
    addReward.addEventListener('click', () => {
        if (rewards.childElementCount >= 8) return;
        const fields = template.content.cloneNode(true);
        for (const input of fields.querySelectorAll('[name]')) {
            input.name = input.name.replace('__N__', String(nextIndex));
        }
        nextIndex += 1;
        rewards.append(fields);
        rewards.lastElementChild.querySelector('input').focus();
        addReward.disabled = rewards.childElementCount >= 8;
    });
    rewards.addEventListener('click', (event) => {
        const button = event.target.closest('[data-remove-reward]');
        if (!button) return;
        button.closest('[data-reward-row]').remove();
        addReward.disabled = false;
        addReward.focus();
    });
}

const itemOptions = new Map();
for (const option of document.querySelectorAll('#item-option-index option')) {
    itemOptions.set(option.value, option.label);
}
for (const form of document.querySelectorAll('[data-option-form]')) {
    const option = form.elements.namedItem('option_id');
    const value = form.elements.namedItem('param');
    const output = form.querySelector('[data-option-preview]');
    const refresh = () => {
        const template = itemOptions.get(option.value);
        output.textContent = template && value.value !== ''
            ? template.replaceAll('#', value.value)
            : (template || '');
    };
    option.addEventListener('input', refresh);
    value.addEventListener('input', refresh);
    refresh();
}
