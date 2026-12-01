(() => {
    'use strict';

    const content = JSON.parse(document.getElementById('fab-run-content').textContent);
    const events = window.createFaBRoguelikeEvents(content);
    const dialogue = content.dialogue;
    const view = document.getElementById('fab-run-view');
    const status = document.getElementById('fab-run-status');
    const saveKey = 'FaBSim:roguelike:v1';
    let saved;
    let run;
    let pending = false;

    function readRun() {
        saved = localStorage.getItem(saveKey);
        run = saved ? JSON.parse(saved) : null;
        if (run && !run.deck) {
            const hero = content.heroes[run.hero];
            const background = hero.backgrounds[run.background];
            const deck = [...hero.core, ...background.cards, ...run.rewards.filter(card => card !== 'skip'), ...run.purchases];
            for (const card of run.removed) {
                const index = deck.indexOf(card);
                if (index >= 0) deck.splice(index, 1);
            }
            const gear = [...background.gear, 'ironrot_plate'];
            run = {...run, deck, gear, inventory: [...gear], powers: [], travel: [], majesticChance: 1, cleansed: false,
                market: run.market ? {...run.market, id: 8} : null,
                rewardFrame: run.offers.length ? {kind: 'cards', mode: 'add', stock: run.offers.filter(id => id !== 'skip'), reroll: {slots: events.rewardSlots}} : null};
        }
    }

    function saveRun(next) {
        if (localStorage.getItem(saveKey) !== saved) {
            readRun();
            render();
            throw new Error('This run changed in another tab.');
        }
        const value = JSON.stringify(next);
        localStorage.setItem(saveKey, value);
        saved = value;
        run = next;
    }

    function paragraph(message, className = '', parent = view) {
        const element = document.createElement('p');
        element.className = className;
        element.textContent = message;
        parent.append(element);
    }

    function narrate(text) {
        if (text) paragraph(text, 'fab-run-dialogue');
    }

    function enableCardPreview(element, image) {
        image.draggable = false;
        element.dataset.cardDetailPreview = '';
        element.addEventListener('mouseenter', event => {
            if (!element.disabled) window.ShowCardDetail(event, element);
        });
        element.addEventListener('mouseleave', () => window.HideCardDetail());
        element.addEventListener('focus', () => {
            if (!element.matches(':focus-visible')) return;
            const {left, top, width, height} = element.getBoundingClientRect();
            window.ShowCardDetail({target: element, clientX: left + width / 2, clientY: top + height / 2},
                element, {skipDelay: true});
        });
        element.addEventListener('blur', () => window.HideCardDetail());
    }

    function button(label, action, parent = view, description = '', imageSrc = '') {
        const element = document.createElement('button');
        element.type = 'button';
        element.className = imageSrc ? 'fab-run-button fab-run-card' : 'fab-run-button';
        if (description || imageSrc) {
            const layout = document.createElement('span');
            layout.className = 'fab-run-button-layout';
            if (imageSrc) {
                layout.className += ' fab-run-button-layout-with-art';
                const image = document.createElement('img');
                image.src = imageSrc;
                image.alt = '';
                layout.append(image);
                enableCardPreview(element, image);
            }
            const copy = document.createElement('span');
            copy.className = 'fab-run-button-copy';
            const title = document.createElement('strong');
            title.textContent = label;
            copy.append(title);
            if (description) {
                const detail = document.createElement('small');
                detail.textContent = description;
                copy.append(detail);
            }
            layout.append(copy);
            element.append(layout);
        } else {
            element.textContent = label;
        }
        element.disabled = pending;
        element.addEventListener('click', async () => {
            if (pending) return;
            window.HideCardDetail?.(true);
            status.textContent = '';
            pending = true;
            view.querySelectorAll('button').forEach(item => { item.disabled = true; });
            try {
                await action();
            } catch (error) {
                status.textContent = error.message;
            } finally {
                pending = false;
                view.querySelectorAll('button').forEach(item => { item.disabled = false; });
            }
        });
        parent.append(element);
        return element;
    }

    function choices() {
        const parent = document.createElement('div');
        parent.className = 'fab-run-choices';
        view.append(parent);
        return parent;
    }

    async function request(action, fields) {
        const response = await fetch('/TCGEngine/FaBSim/Roguelike/api.php', {
            method: 'POST', headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({action, runId: run.id, ...fields})
        });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || 'FaBSim could not load the encounter.');
        return result;
    }

    function battleURL(battle) {
        return '/TCGEngine/NextTurn.php?' + new URLSearchParams({
            folderPath: 'FaBSim', playerID: '1', gameName: battle.gameName, authKey: battle.authKey
        });
    }

    async function startEncounter(opponent) {
        const {hero, background, round, health, deck, gear, powers} = run;
        const earlierSave = saved;
        status.textContent = 'Preparing your match…';
        const battle = await request('start', {hero, background, round, health, deck, gear, powers, opponent});
        if (earlierSave !== saved) throw new Error('This run changed in another tab.');
        saveRun({...run, encounterPreview: null, battle: {...battle, opponent}});
        location.assign(battleURL(battle));
    }

    async function checkBattle(background = false) {
        const earlierSave = saved;
        const {winner, health} = await request('status', run.battle);
        if (!winner || earlierSave !== saved || (background && pending)) return;
        const won = winner === 1;
        const {opponent} = run.battle;
        const cave = opponent === content.cave.id;
        const finalRound = Boolean(run.archiveFight) || run.round === content.rounds.length - 1;
        const next = {...run, battle: null, health: won ? Math.min(99, Math.max(cave ? 20 : 1, health)) : 0,
            result: !won ? 'lost' : finalRound ? 'won' : '', finalOpponent: won && finalRound ? opponent : null,
            gold: run.gold + (won && !finalRound ? (cave || run.round < 3 ? 2 : 3) : 0),
            powers: won && health <= 5 ? run.powers.map(id => {
                const rank = Number(id.slice(5));
                return rank >= 611 && rank < 616 ? 'rogue' + (rank + 1) : id;
            }) : run.powers};
        if (won && !cave && !run.archiveFight) {
            next.routeHistory = {...run.routeHistory, [run.round]: opponent};
        }
        next.rewardFrame = won && !finalRound ? {...events.offer(next, {slots: events.rewardSlots}), cave, opponent} : null;
        update(next);
    }

    function setupHeading(text, parent = view, tag = 'h3') {
        const heading = document.createElement(tag);
        heading.textContent = text;
        heading.tabIndex = -1;
        parent.append(heading);
        return heading;
    }

    function showSetup(focus = false) {
        view.replaceChildren();
        narrate(dialogue.tavern.welcome);
        narrate(dialogue.tavern.hero);
        const heading = setupHeading('Choose a hero');
        const parent = cardChoices();
        for (const [id, hero] of Object.entries(content.heroes)) {
            cardButton(hero.name, hero.hero, () => showBounty(id), parent);
        }
        if (focus) heading.focus();
    }

    function showBounty(hero) {
        view.replaceChildren();
        narrate(dialogue.tavern.bounty);
        const heading = setupHeading('Choose a bounty');
        const parent = cardChoices();
        cardButton('The bounty for Ira', 'rogue008', () => showBackground(hero), parent);
        button('Back', () => showSetup(true));
        heading.focus();
    }

    function showBackground(hero) {
        view.replaceChildren();
        narrate(dialogue.tavern.background);
        const heading = setupHeading('Choose a background to begin');
        const parent = choices();
        parent.classList.add('fab-run-backgrounds');
        for (const [id, background] of Object.entries(content.heroes[hero].backgrounds)) {
            // Arakni's backgrounds all share Spider's Bite as their first weapon.
            const art = hero === 'arakni' ? background.gear[1] : background.gear[0];
            const choice = button(background.name, () => beginRun(hero, id), parent, '', `/TCGEngine/FaBSim/WebpImages/${art}.webp`);
            const copy = choice.querySelector('.fab-run-button-copy');
            const title = copy.firstElementChild;
            title.id = `fab-background-${id}`;
            choice.setAttribute('aria-labelledby', title.id);

            const loadout = document.createElement('span');
            loadout.className = 'fab-run-background-loadout';
            loadout.id = `${title.id}-loadout`;
            for (const [label, cards] of [['Equipment', background.gear], ['Cards added to your deck', background.cards]]) {
                const detail = document.createElement('small');
                const heading = document.createElement('b');
                heading.textContent = label;
                detail.append(heading, ` ${formatCardList(cards)}`);
                loadout.append(detail);
            }
            copy.append(loadout);
            choice.setAttribute('aria-describedby', loadout.id);
        }
        button('Back', () => showBounty(hero));
        heading.focus();
    }

    function beginRun(hero, background) {
        const id = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
        const starter = content.heroes[hero];
        const selected = starter.backgrounds[background];
        const gear = [...selected.gear, 'ironrot_plate'];
        const next = {id, hero, background, round: 0, health: starter.startHealth,
            deck: [...starter.core, ...selected.cards], gear, inventory: [...gear], powers: [], travel: [],
            rewardFrame: null, battle: null, result: '', market: null, majesticChance: 1, cleansed: false,
            archiveFight: null, gold: 3, healPrice: 1, removePrice: 1, rerolls: 2,
            route: content.rounds.map(entries => events.pick(Object.keys(entries), 2))};
        next.travel = [{...events.offer(next, {slots: ['Power', 'Power', 'Power']}), mandatory: true, openingReward: true}];
        update(next);
    }

    function update(next) {
        saveRun(next);
        render();
    }

    function cardChoices() {
        const parent = choices();
        parent.classList.add('fab-run-card-choices');
        return parent;
    }

    function actionRow() {
        const parent = document.createElement('div');
        parent.className = 'fab-run-actions';
        view.append(parent);
        return parent;
    }

    function cardButton(label, card, action, parent, description = '', priceText = '') {
        const element = button(label, action, parent);
        if (description) element.setAttribute('aria-description', description);

        const image = document.createElement('img');
        image.alt = label;
        image.addEventListener('error', () => {
            element.classList.remove('fab-run-image-choice');
            delete element.dataset.cardDetailPreview;
            image.replaceWith(document.createTextNode(label));
        }, {once: true});
        element.classList.add('fab-run-image-choice');
        element.replaceChildren(image);
        enableCardPreview(element, image);
        if (priceText) {
            const price = document.createElement('span');
            price.className = 'fab-run-card-price';
            price.textContent = priceText;
            element.classList.add('fab-run-priced-card');
            element.append(price);
        }
        image.src = `/TCGEngine/FaBSim/WebpImages/${card}.webp`;
    }

    function showCardChoice(frame, finish, reroll) {
        const titles = {add: 'Choose a reward', remove: 'Choose a card to remove', removeAll: 'Choose a card to remove every copy of',
            copy: 'Choose a card to copy', duplicate: 'Choose a card to copy twice'};
        paragraph(titles[frame.mode] + '.');
        const parent = cardChoices();
        for (const card of frame.stock) {
            const select = () => finish(events.choose(run, frame, card));
            const power = content.legacy.powers[card];
            cardButton(content.cardNames[card] || card, card, select, parent, power?.text || content.gearSlots[card]);
        }
        const canSkip = !frame.mandatory || !frame.stock.length;
        const canReroll = run.rerolls > 0 && frame.reroll && frame.stock.length;
        if (canSkip || canReroll) {
            const actions = actionRow();
            if (canSkip) button('Skip', () => finish(run), actions);
            if (canReroll) button(`Reroll (${run.rerolls} left)`, () => {
                const next = {...run, rerolls: run.rerolls - 1};
                reroll(next, {...frame, ...events.offer(next, frame.reroll)});
            }, actions);
        }
    }

    function showRewards() {
        const frame = run.rewardFrame;
        narrate(dialogue.combat[frame.opponent]?.victory);
        showCardChoice(frame, next => {
            const round = run.round + (frame.cave ? 0 : 1);
            let travel;
            if (frame.cave) travel = [events.event(10)];
            else {
                travel = [events.crossroads(next)];
                if (content.marketRounds.includes(round)) travel.push(events.event(8));
                if (round === content.cave.round) travel.push({kind: 'cave'});
            }
            update({...next, round, travel, rewardFrame: null});
        }, (next, rewardFrame) => update({...next, rewardFrame}));
    }

    function showTravel(frame) {
        const remaining = run.travel.slice(1);
        if (frame.kind === 'cards') {
            if (frame.openingReward) narrate(dialogue.tavern.reward);
            showCardChoice(frame, next => update({...next, travel: remaining}),
                (next, replacement) => update({...next, travel: [replacement, ...remaining]}));
        } else if (frame.kind === 'crossroads') {
            narrate(dialogue.travel.crossroads);
            const parent = choices();
            for (const id of frame.ids) button(content.legacy.events[id].name, () =>
                update({...run, travel: [events.event(id), ...remaining]}), parent);
        } else if (frame.kind === 'cave') {
            narrate(dialogue.travel.cave);
            const parent = choices();
            button('Explore the cave', () => update({...run, encounterPreview: content.cave.id}), parent, content.cave.enemy.name);
            button('Continue past the cave', () => update({...run, travel: remaining}), parent);
        } else {
            const info = content.legacy.events[frame.id];
            narrate((run.health <= 1 && info.lowHealthText) || info.text || info.name);
            const parent = choices();
            for (const [label, resolve, available = true] of events.actions(run, frame)) {
                if (!available) continue;
                button(label, () => {
                    const {steps = [], ...changes} = resolve();
                    update({...run, ...changes, travel: [...steps, ...remaining]});
                }, parent);
            }
        }
    }

    function showMarket() {
        const id = run.market.id;
        paragraph(content.legacy.events[id].name);
        narrate(id === 8 && run.market.removing ? dialogue.travel.marketReflection : content.legacy.events[id].text);
        function marketUpdate(changes) {
            update({...run, ...changes});
        }
        if (run.market.removing) {
            paragraph(`Choose a card to remove for ${run.removePrice} gold.`);
            const parent = cardChoices();
            for (const card of new Set(run.deck)) cardButton(content.cardNames[card] || card, card, () =>
                update({...events.choose(run, {mode: 'remove'}, card), market: {...run.market, removing: false},
                    gold: run.gold - run.removePrice, removePrice: run.removePrice + 1}), parent);
            button('Back to market', () => marketUpdate({market: {...run.market, removing: false}}), actionRow());
            return;
        }
        const parent = cardChoices();
        parent.classList.add('fab-run-market-stock');
        for (const card of run.market.stock) {
            const price = events.price(id, card);
            const power = content.legacy.powers[card];
            cardButton(content.cardNames[card] || card, card, () => {
                if (run.gold < price) throw new Error('You cannot afford this card.');
                update({...events.take(run, card), market: {...run.market, stock: run.market.stock.filter(item => item !== card)},
                    gold: run.gold - price});
            }, parent, power?.text, `${price} gold`);
        }
        const actions = actionRow();
        const recovery = Math.max(0, Math.min(5, content.heroes[run.hero].startHealth - run.health));
        if (id === 8 && recovery > 0) button('Visit the healer', () => {
            if (run.gold < run.healPrice) throw new Error('You cannot afford healing.');
            marketUpdate({health: run.health + recovery, gold: run.gold - run.healPrice, healPrice: run.healPrice + 1});
        }, actions, `${run.healPrice} gold · Recover ${recovery} health`);
        if (id === 8 && run.deck.length) button('Remove a card', () => {
            if (run.gold < run.removePrice) throw new Error('You cannot afford to remove a card.');
            marketUpdate({market: {...run.market, removing: true}});
        }, actions, `${run.removePrice} gold`);
        button('Leave the market', () => marketUpdate({market: null}), actions);
    }

    function formatCardList(cards, showSingles = false) {
        const counts = new Map();
        for (const card of cards) counts.set(card, (counts.get(card) || 0) + 1);
        return [...counts].map(([card, count]) => {
            const name = content.cardNames[card] || card;
            return count > 1 || showSingles ? `${count}× ${name}` : name;
        }).join(', ');
    }

    function openRunDialog(opener, title) {
        const dialog = document.createElement('dialog');
        dialog.className = 'fab-run-dialog';
        dialog.setAttribute('aria-labelledby', 'fab-run-dialog-title');
        setupHeading(title, dialog, 'h2').id = 'fab-run-dialog-title';
        const close = document.createElement('button');
        close.type = 'button';
        close.textContent = 'Close';
        close.autofocus = true;
        close.addEventListener('click', () => dialog.close());
        const body = document.createElement('div');
        body.className = 'fab-run-dialog-body';
        dialog.append(body, close);
        dialog.addEventListener('close', () => dialog.remove());
        view.append(dialog);
        opener.focus();
        dialog.showModal();
        return body;
    }

    function showRunCards(body) {
        body.replaceChildren();
        const deck = document.createElement('p');
        deck.textContent = formatCardList(run.deck, true) || 'Empty deck';
        body.append(deck);
        if (run.powers.length) {
            const powers = document.createElement('p');
            powers.textContent = run.powers.map(id => content.cardNames[id]).join(', ');
            body.append(powers);
        }
        if (!run.battle && run.inventory.length) {
            const outfit = document.createElement('div');
            outfit.className = 'fab-run-choices';
            const hands = ['Hand', 'Off-Hand', 'Two hands'];
            const equipped = [...run.gear];
            for (const [position, card] of run.inventory.entries()) {
                const slot = content.gearSlots[card];
                const index = equipped.indexOf(card);
                if (index >= 0) equipped.splice(index, 1);
                button(content.cardNames[card], () => {
                    let gear = [...run.gear];
                    if (index >= 0) gear.splice(gear.indexOf(card), 1);
                    else {
                        if (slot === 'Two hands') gear = gear.filter(id => !hands.includes(content.gearSlots[id]));
                        else if (hands.includes(slot)) {
                            gear = gear.filter(id => content.gearSlots[id] !== 'Two hands' && (slot !== 'Off-Hand' || content.gearSlots[id] !== 'Off-Hand'));
                            const held = gear.filter(id => hands.includes(content.gearSlots[id]));
                            if (held.length >= 2) gear.splice(gear.indexOf(held[held.length - 1]), 1);
                        } else gear = gear.filter(id => content.gearSlots[id] !== slot);
                        gear.push(card);
                    }
                    saveRun({...run, gear});
                    showRunCards(body);
                    // The action wrapper enables the rebuilt buttons when it settles.
                    const replacement = body.querySelectorAll('button')[position];
                    replacement.disabled = false;
                    replacement.focus();
                }, outfit, index >= 0 ? `Unequip · ${slot}` : `Equip · ${slot}`);
            }
            body.append(outfit);
        }
    }

    function previewEncounter(id) {
        update({...run, encounterPreview: id});
        document.getElementById('fab-encounter-heading')?.focus();
    }

    function showRunStats(parent) {
        const stats = document.createElement('div');
        stats.className = 'fab-run-stats';
        stats.setAttribute('role', 'group');
        stats.setAttribute('aria-label', 'Run stats');
        for (const [type, label, total] of [
            ['life', 'Life', run.health],
            ['cards', 'Cards in deck', run.deck.length],
            ['gold', 'Gold', run.gold]
        ]) {
            const counter = document.createElement(type === 'cards' ? 'button' : 'span');
            counter.className = `fab-run-stat fab-run-stat-${type}`;
            if (type === 'cards') {
                counter.type = 'button';
                counter.setAttribute('aria-haspopup', 'dialog');
                counter.addEventListener('click', () => {
                    if (!pending) showRunCards(openRunDialog(counter, 'Your deck, equipment, and powers'));
                });
            } else {
                counter.setAttribute('role', 'img');
            }
            counter.setAttribute('aria-label', `${label}: ${total}`);
            counter.title = label;
            counter.textContent = total;
            stats.append(counter);
        }
        parent.append(stats);
    }

    function showAbandonButton(parent) {
        const door = document.createElement('button');
        door.type = 'button';
        door.className = 'fab-run-door';
        door.setAttribute('aria-label', 'Abandon run');
        door.setAttribute('aria-haspopup', 'dialog');
        door.title = 'Abandon run';
        const icon = document.createElement('img');
        icon.src = '/TCGEngine/Assets/Images/icons/zendo-logout.svg';
        icon.alt = '';
        icon.width = 24;
        icon.height = 24;
        door.append(icon);
        door.addEventListener('click', () => {
            if (pending) return;
            const body = openRunDialog(door, 'Abandon run?');
            paragraph('This clears the run saved in this browser.', '', body);
            button('Abandon this run', showNewRun, body);
        });
        parent.append(door);
    }

    function showRouteMap() {
        const map = document.createElement('div');
        map.className = 'fab-run-map';
        map.setAttribute('role', 'group');
        map.setAttribute('aria-labelledby', 'fab-route-heading');
        view.append(map);

        const header = document.createElement('div');
        header.className = 'fab-run-map-header';
        showRunStats(header);
        const location = document.createElement('div');
        location.className = 'fab-run-location';
        const heading = setupHeading('Act I · Solana Frontier', location, 'h2');
        heading.id = 'fab-route-heading';
        showAbandonButton(location);
        header.append(location);
        map.append(header);

        const field = document.createElement('div');
        field.className = 'fab-run-map-field';
        map.append(field);
        const canvas = document.createElement('canvas');
        canvas.width = 1000;
        canvas.height = 700;
        canvas.setAttribute('aria-hidden', 'true');
        field.append(canvas);
        const rows = run.route.map((ids, round) => ids.map((id, index) => ({
            id,
            x: ids.length === 1 ? 50 : 30 + 40 * index / (ids.length - 1) + (round % 2 ? 4 : -4),
            y: run.route.length === 1 ? 50 : 91 - 82 * round / (run.route.length - 1),
            visited: run.routeHistory?.[round] === id
        })));

        const ctx = canvas.getContext('2d');
        if (ctx) {
            ctx.setLineDash([3, 8]);
            ctx.lineCap = 'round';
            function branch(node, junction, reached) {
                ctx.strokeStyle = reached ? '#743619' : '#47341c99';
                ctx.lineWidth = reached ? 4 : 3;
                ctx.beginPath();
                ctx.moveTo(node.x * 10, node.y * 7);
                ctx.quadraticCurveTo(node.x * 10, junction * 7, canvas.width / 2, junction * 7);
                ctx.stroke();
            }
            for (let index = 1; index < rows.length; index++) {
                const previous = rows[index - 1];
                const next = rows[index];
                const junction = (previous[0].y + next[0].y) / 2;
                for (const node of previous) branch(node, junction, node.visited);
                for (const node of next) branch(node, junction, node.visited);
            }
        }

        for (const [round, nodes] of rows.entries()) {
            for (const {id, x, y, visited} of nodes) {
                const opponent = content.rounds[round][id];
                const active = round === run.round;
                const marker = active
                    ? button('', () => startEncounter(id), field)
                    : field.appendChild(document.createElement('span'));
                marker.className = 'fab-run-map-marker';
                marker.dataset.state = active ? 'available' : visited ? 'visited' : round < run.round ? 'passed' : 'ahead';
                marker.style.left = x + '%';
                marker.style.top = y + '%';
                if (active) {
                    marker.setAttribute('aria-label', `${opponent.route}: ${opponent.name}, ${opponent.health} life`);
                } else {
                    marker.title = opponent.name + (visited ? ' · Defeated' : '');
                    marker.setAttribute('aria-label', `Encounter ${round + 1}: ${opponent.name}${visited ? ', defeated' : ''}`);
                    marker.setAttribute('role', 'img');
                }
                const icon = document.createElement('span');
                icon.setAttribute('aria-hidden', 'true');
                icon.textContent = visited ? '✓' : round === rows.length - 1 ? '♛' : '⚔';
                marker.append(icon);
                if (active) {
                    const portrait = document.createElement('img');
                    portrait.alt = '';
                    portrait.hidden = true;
                    portrait.addEventListener('load', () => {
                        icon.hidden = true;
                        portrait.hidden = false;
                    }, {once: true});
                    portrait.src = `/TCGEngine/FaBSim/concat/${id}.webp`;
                    marker.append(portrait);
                    const tooltip = document.createElement('div');
                    tooltip.className = 'fab-run-map-tooltip';
                    tooltip.setAttribute('aria-hidden', 'true');
                    if (y < 28) tooltip.classList.add('fab-run-map-tooltip-below');
                    tooltip.style.setProperty('--node-x', x + '%');
                    tooltip.style.top = y + '%';
                    const title = document.createElement('strong');
                    title.textContent = opponent.route;
                    tooltip.append(title, `${opponent.name} · ${opponent.health} life`);
                    field.append(tooltip);
                }
            }
        }
        const story = document.createElement('div');
        story.className = 'fab-run-map-story';
        map.append(story);
        paragraph(dialogue.route[run.round], 'fab-run-dialogue', story);
    }

    function showEncounterPreview() {
        const id = run.encounterPreview;
        const opponent = id === content.cave.id ? content.cave.enemy
            : content.archive[id] || content.rounds[run.round][id];
        setupHeading(opponent.name).id = 'fab-encounter-heading';
        narrate(dialogue.combat[id]?.intro);
        const actions = actionRow();
        button('Play Encounter', () => startEncounter(id), actions);
        button('Back', () => {
            update({...run, encounterPreview: null});
            document.getElementById('fab-route-heading')?.focus();
        }, actions);
    }

    function render() {
        window.HideCardDetail?.(true);
        view.replaceChildren();
        if (!run) return showSetup();
        const {round, battle, result, rewardFrame, market, travel, encounterPreview} = run;
        const showingMap = !run.archiveFight && !result && !battle && !rewardFrame && !market && !travel.length;
        if (showingMap) {
            showRouteMap();
            return;
        }
        const header = document.createElement('div');
        header.className = 'fab-run-header';
        showRunStats(header);
        if (!result) showAbandonButton(header);
        view.append(header);
        if (result) {
            if (result === 'won') narrate(dialogue.combat[run.finalOpponent]?.victory);
            paragraph(result === 'won' ? 'Run complete. You won the final encounter.' : 'Run ended in defeat.');
            if (result === 'won' && !run.archiveFight) narrate(dialogue.tavern.ending);
            button('New run', showNewRun);
            return;
        }
        if (run.archiveFight) paragraph('Legacy encounter');
        if (battle) {
            const opponent = battle.opponent === content.cave.id ? content.cave.enemy
                : (content.archive[battle.opponent] || content.rounds[round][battle.opponent]);
            paragraph(`Your match against ${opponent.name} is ready.`);
            const parent = choices();
            button('Resume match', () => location.assign(battleURL(battle)), parent);
            button('Check result', async () => {
                await checkBattle();
                if (run.battle) status.textContent = 'The encounter is still in progress.';
            }, parent);
            const retry = document.createElement('details');
            const summary = document.createElement('summary');
            summary.textContent = 'Restart encounter';
            const explanation = document.createElement('p');
            explanation.textContent = 'Start this fight over with the health and deck you brought into it.';
            retry.append(summary, explanation);
            button('Start fight over', async () => {
                await checkBattle();
                if (run.battle === battle) await startEncounter(battle.opponent);
            }, retry);
            view.append(retry);
        } else if (encounterPreview) {
            showEncounterPreview();
        } else if (rewardFrame) {
            showRewards();
        } else if (market) {
            showMarket();
        } else if (travel.length) {
            showTravel(travel[0]);
        } else {
            const parent = choices();
            const id = run.archiveFight;
            const opponent = content.archive[id];
            button(`Fight ${opponent.name}`, () => previewEncounter(id), parent,
                `${opponent.health} life`, `/TCGEngine/FaBSim/concat/${id}.webp`);
        }
    }

    function showNewRun() {
        saveRun(null);
        render();
    }

    async function refresh() {
        try {
            readRun();
            render();
            if (run?.battle && !pending) await checkBattle(true);
        } catch (error) {
            status.textContent = error.message;
        }
    }

    window.addEventListener('keydown', event => {
        if (event.key === 'Escape') window.HideCardDetail(true);
    });
    window.addEventListener('pageshow', refresh);
    window.addEventListener('storage', event => {
        if (event.key === saveKey) refresh();
    });
})();
