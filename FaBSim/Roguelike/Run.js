(() => {
    'use strict';

    const content = JSON.parse(document.getElementById('fab-run-content').textContent);
    const worldContent = content.world;
    const events = window.createFaBRoguelikeEvents(content);
    const dialogue = content.dialogue;
    const view = document.getElementById('fab-run-view');
    const status = document.getElementById('fab-run-status');
    const saveKey = 'FaBSim:roguelike:v1';
    const testSaveKey = 'FaBSim:roguelike:local-test:v1';
    const localTools = document.getElementById('fab-run-dev-tools');
    const devTools = localTools && ['localhost', '127.0.0.1', '[::1]'].includes(location.hostname) ? localTools : null;
    let testMode = Boolean(devTools && sessionStorage.getItem(testSaveKey) !== null);
    let saved;
    let run;
    let pending = false;

    function runStorage() {
        return testMode ? [sessionStorage, testSaveKey] : [localStorage, saveKey];
    }

    function readRun() {
        const [storage, key] = runStorage();
        saved = storage.getItem(key);
        run = saved ? JSON.parse(saved) : null;
        if (run && !run.deck && content.heroes[run.hero]) {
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
        if (worldContent && run?.result === 'won' && run.finalOpponent === 'rogue008'
            && !run.campaign && !run.archiveFight && !run.world) {
            run = {...run, result: '', world: {location: worldContent.start, completed: []}};
        }
        if (run?.act && activeAct()) {
            const act = activeAct();
            const legacyRound = run.act === 'savage_lands' && run.route?.length === 2 && run.round === 1;
            const regionalHunts = run.regionalHunts ?? (run.regionalHunt ? {[act.rounds.length - 1]: run.regionalHunt} : {});
            const next = {...run, round: legacyRound ? 2 : run.round, regionalHunts};
            const offers = regionalOffers(act, next);
            if (JSON.stringify([run.route, run.huntRoute]) !== JSON.stringify([offers.route, offers.huntRoute])) {
                saveRun({...next, ...offers});
            } else {
                run = next;
            }
        }
        if (run?.travel?.[0]?.openingReward && !run.travel[0].reroll?.opening) {
            run = {...run, travel: [events.openingOffer(run), ...run.travel.slice(1)]};
        }
    }

    function saveRun(next) {
        const [storage, key] = runStorage();
        if (storage.getItem(key) !== saved) {
            readRun();
            render();
            throw new Error('This run changed in another tab.');
        }
        const value = JSON.stringify(next);
        storage.setItem(key, value);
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
                view.querySelectorAll('button').forEach(item => { item.disabled = item.dataset.unaffordable !== undefined; });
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
        const {hero, background, round, health, deck, gear, powers, act, campaign, washedScent} = run;
        const earlierSave = saved;
        status.textContent = 'Preparing your match…';
        const battle = await request('start', {hero, background, round, health, deck, gear, powers, opponent, act, campaign, washedScent});
        if (earlierSave !== saved) throw new Error('This run changed in another tab.');
        saveRun({...run, encounterPreview: null, battle: {...battle, opponent}});
        location.assign(battleURL(battle));
    }

    async function checkBattle(background = false) {
        const earlierSave = saved;
        const {winner, health, draw} = await request('status', run.battle);
        if ((!winner && !draw) || earlierSave !== saved || (background && pending)) return;
        const {opponent} = run.battle;
        if (draw) {
            update({...run, battle: null, encounterPreview: opponent});
            status.textContent = 'The encounter ended in a stalemate. You can retry it.';
            return;
        }
        const won = winner === 1;
        const cave = opponent === content.cave.id;
        const detour = Boolean(activeAct()?.detours?.[run.round]?.[opponent]);
        const finalRound = Boolean(run.archiveFight) || (!detour && run.round === activeRounds().length - 1);
        const reachedWorld = Boolean(worldContent) && won && finalRound && !run.archiveFight && !run.campaign;
        const enemy = encounterInfo(opponent);
        const rewardGold = enemy.gold ?? (cave || (!run.act && run.round < 3) ? 2 : 3);
        const next = {...run, battle: null, health: won ? Math.min(99, Math.max(cave ? 20 : 1, health)) : 0,
            result: !won ? 'lost' : finalRound && !reachedWorld ? 'won' : '', finalOpponent: won && finalRound ? opponent : null,
            gold: run.gold + (won && !finalRound ? rewardGold : 0)};
        if (won && !cave && !detour && !run.archiveFight) {
            next.routeHistory = {...run.routeHistory, [run.round]: opponent};
        }
        if (won && detour) next.regionalHunts = {...run.regionalHunts, [run.round]: opponent};
        if (reachedWorld) {
            next.world = run.act
                ? {location: run.act, completed: [...run.world.completed, run.act]}
                : {location: worldContent.start, completed: []};
            next.act = null;
            next.travel = [];
        }
        const reward = () => enemy.reward ? {mode: 'add', stock: [enemy.reward]} : events.offer(next,
            {slots: detour ? ['Power', 'Power', 'Power'] : events.rewardSlots, rarity: detour ? 'Rare' : ''});
        const recovery = won && !run.archiveFight ? events.trailRecovery(run, next.health, opponent) : 0;
        next.health += recovery;
        next.rewardFrame = won && !finalRound ? {...reward(), cave, detour, opponent, recovery} : null;
        update(next);
        if (reachedWorld) document.getElementById('fab-world-heading')?.focus();
    }

    function activeAct() {
        const region = worldContent?.regions[run.act];
        return run.campaign ? region?.act : region?.legacyAct ?? region?.act;
    }

    function contentPackPaused() {
        return !worldContent && Boolean(run && (!content.heroes[run.hero] || run.act || run.world?.completed.length));
    }

    function activeRounds() {
        return activeAct()?.rounds ?? content.rounds;
    }

    function regionalOffers(act, state = {}) {
        function offer(pool, savedChoices, selected) {
            const ids = Object.keys(pool);
            if (ids.length !== 3) return ids;
            const required = ids.includes(selected) ? [selected] : [];
            const savedPair = savedChoices?.length === 2 && new Set(savedChoices).size === 2
                && savedChoices.every(id => ids.includes(id)) && required.every(id => savedChoices.includes(id));
            if (savedPair) return savedChoices;
            const pair = [...required, ...events.pick(ids.filter(id => !required.includes(id)), 2 - required.length)];
            return ids.filter(id => pair.includes(id));
        }
        const current = state.battle?.opponent ?? state.rewardFrame?.opponent ?? state.encounterPreview;
        const route = act.rounds.map((pool, round) => offer(pool, state.route?.[round],
            state.routeHistory?.[round] ?? (round === state.round ? current : null)));
        const huntRoute = Object.fromEntries(Object.entries(act.detours ?? {}).map(([round, pool]) => [round,
            offer(pool, state.huntRoute?.[round], state.regionalHunts?.[round] ?? (Number(round) === state.round ? current : null))]));
        return {route, huntRoute};
    }

    function encounterInfo(id) {
        return run.act ? activeRounds()[run.round][id] ?? activeAct()?.detours?.[run.round]?.[id] ?? activeAct()?.retiredBosses?.[id]
            : id === content.cave.id ? content.cave.enemy
            : content.archive[id] || content.rounds[run.round][id];
    }

    function setupHeading(text, parent = view, tag = 'h3') {
        const heading = document.createElement(tag);
        heading.textContent = text;
        heading.tabIndex = -1;
        parent.append(heading);
        return heading;
    }

    function setupStep(step, title, back, hero, background) {
        view.replaceChildren();
        view.classList.add('fab-setup');
        const bar = document.createElement('div');
        bar.className = 'fab-step';
        view.append(bar);
        if (back) {
            button('Back', back, bar);
        } else {
            const home = document.createElement('a');
            home.href = 'MainMenu.php';
            home.textContent = 'Main menu';
            bar.append(home);
        }
        const starter = content.heroes[hero];
        const context = [starter?.name, starter?.backgrounds[background]?.name].filter(Boolean);
        paragraph(['Roguelike', ...context].join('  /  '), 'fab-kicker', bar);
        paragraph(`Step ${step} of ${worldContent ? 3 : 2}`, 'fab-step-count', bar);
        return setupHeading(title, view, 'h2');
    }

    function showSetup(focus = false) {
        const heading = setupStep(1, 'Choose a hero');
        narrate(dialogue.tavern.welcome);
        narrate(dialogue.tavern.hero);
        const parent = cardChoices();
        parent.classList.add('fab-heroes');
        for (const [id, hero] of Object.entries(content.heroes)) {
            const choice = cardButton(hero.name, hero.hero, () => showBackground(id), parent);
            const caption = document.createElement('span');
            caption.textContent = hero.name;
            caption.setAttribute('aria-hidden', 'true');
            const health = document.createElement('small');
            health.textContent = `${hero.startHealth} life`;
            caption.append(health);
            choice.append(caption);
            choice.setAttribute('aria-description', health.textContent);
        }
        if (focus) heading.focus();
    }

    function showBackground(hero) {
        const heading = setupStep(2, 'Choose a background to begin', () => showSetup(true), hero);
        narrate(dialogue.tavern.background);
        const parent = choices();
        parent.classList.add('fab-run-backgrounds');
        for (const [id, background] of Object.entries(content.heroes[hero].backgrounds)) {
            // Arakni's backgrounds all share Spider's Bite as their first weapon.
            const art = hero === 'arakni' ? background.gear[1] : background.gear[0];
            const choice = button(background.name, () => worldContent ? showRegion(hero, id) : beginRun(hero, id), parent, '', `/TCGEngine/FaBSim/WebpImages/${art}.webp`);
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
        paragraph(worldContent ? 'Your background determines your starting gear and extra cards.'
            : 'Choose a background to start your run. Progress saves in this browser.', 'fab-step-note');
        heading.focus();
    }

    function showRegion(hero, background) {
        const heading = setupStep(3, 'Choose a region', () => showBackground(hero), hero, background);
        const parent = choices();
        parent.classList.add('fab-regions');
        const frontier = worldContent.start;
        button(worldContent.regions[frontier].name, () => beginRun(hero, background, frontier), parent,
            'Track Ira across the frontier.').classList.add('fab-solana');
        for (const [id, region] of Object.entries(worldContent.regions)) {
            if (!region.act) continue;
            const kit = region.act.starterKits?.[hero];
            const supplies = kit ? ' Expedition supplies include ' +
                formatCardList([...kit.gear, ...kit.cards]) + `. Rations restore up to ${region.act.trailRecovery} life after the first victory.` : '';
            button(region.name, () => beginRun(hero, background, id), parent,
                'Follow the missing hunting party and take on optional hunts.' + supplies).classList.add('fab-savage');
        }
        paragraph('Choosing a region starts your run. Progress saves in this browser.', 'fab-step-note');
        heading.focus();
    }

    function createRun(hero, background, campaign) {
        const id = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
        const starter = content.heroes[hero];
        return {id, hero, background, round: 0, health: starter.startHealth,
            ...events.starterLoadout(hero, background, campaign), powers: [], travel: [],
            rewardFrame: null, battle: null, result: '', market: null, majesticChance: 1, cleansed: false,
            archiveFight: null, gold: 3, healPrice: 1, removePrice: 1, rerolls: 2,
            route: content.rounds.map(entries => events.pick(Object.keys(entries), 2))};
    }

    function beginRun(hero, background, campaign = 'solana_frontier') {
        const next = createRun(hero, background, campaign);
        next.campaign = campaign;
        const act = worldContent?.regions[campaign]?.act;
        if (act) {
            next.act = campaign;
            next.actArrival = Boolean(act.intro);
            Object.assign(next, regionalOffers(act));
        }
        next.travel = [events.openingOffer(next)];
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
        if (parent.classList.contains('fab-powers') || card === 'rogue604' || (card === 'rogue709' && run.act === 'savage_lands') || /^rogue61[1-6]$/.test(card)) {
            const rules = document.createElement('span');
            rules.className = 'fab-run-power-rules';
            rules.textContent = description;
            if (parent.classList.contains('fab-powers')) rules.setAttribute('aria-hidden', 'true');
            element.append(rules);
        }
        if (priceText) {
            const price = document.createElement('span');
            price.className = 'fab-run-card-price';
            price.textContent = priceText;
            element.classList.add('fab-run-priced-card');
            element.append(price);
        }
        image.src = `/TCGEngine/FaBSim/WebpImages/${card}.webp`;
        return element;
    }

    function showCardChoice(frame, finish, reroll) {
        const titles = {add: 'Choose a reward', remove: 'Choose a card to remove', removeAll: 'Choose a card to remove every copy of',
            copy: 'Choose a card to copy', duplicate: 'Choose a card to copy twice',
            pitchCard: 'Choose a card to change', pitchColor: 'Choose its new pitch color'};
        if (!frame.openingReward) paragraph(titles[frame.mode] + '.');
        const parent = cardChoices();
        if (frame.openingReward) parent.classList.add('fab-powers');
        const stock = frame.stock.filter(card => events.canCollect(run, card));
        for (const card of stock) {
            const select = () => finish(events.choose(run, frame, card), card);
            const powerText = events.powerText(run, card);
            cardButton(content.cardNames[card] || card, card, select, parent, powerText || content.gearSlots[card]);
        }
        const canSkip = !frame.mandatory || !stock.length;
        const canReroll = run.rerolls > 0 && frame.reroll && stock.length;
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
        narrate(encounterInfo(frame.opponent)?.dialogue?.victory ?? dialogue.combat[frame.opponent]?.victory);
        if (frame.recovery) paragraph(`Trail rations restored ${frame.recovery} life.`);
        showCardChoice(frame, next => {
            const round = run.round + (frame.cave || frame.detour ? 0 : 1);
            let travel;
            if (frame.cave) travel = [events.event(10)];
            else if (frame.detour) travel = run.travel.filter(stop => stop.kind !== 'regionalDetour');
            else if (run.act) travel = regionalTravel(round);
            else {
                travel = [events.crossroads(next)];
                if (content.marketRounds.includes(round)) travel.push(events.event(8));
                if (round === content.cave.round) travel.push({kind: 'cave'});
            }
            update({...next, round, travel, rewardFrame: null});
        }, (next, rewardFrame) => update({...next, rewardFrame}));
    }

    function regionalTravel(round) {
        const act = activeAct();
        const stops = [];
        if (act?.travel?.[round]?.length) stops.push({kind: 'regionalCrossroads', ids: act.travel[round]});
        if (act?.detours?.[round]) stops.push({kind: 'regionalDetour'});
        return stops;
    }

    function isRegionalMapStop(frame) {
        return frame.kind === 'regionalCrossroads' || frame.kind === 'regionalDetour';
    }

    function visitRegionalEvent(id) {
        update({...run, openingTravelDone: run.openingTravelDone || run.round === 0,
            regionalHistory: {...run.regionalHistory, [run.round]: id},
            travel: [{kind: 'regionalEvent', id}, ...run.travel.filter(stop => stop.kind !== 'regionalCrossroads')]});
    }

    function showTravel(frame) {
        const remaining = run.travel.slice(1);
        if (frame.kind === 'regionalResult') {
            showRegionalResult(frame, remaining);
        } else if (frame.kind === 'cards') {
            if (frame.openingReward) {
                view.classList.add('fab-setup');
                setupHeading('Choose a starting power', view, 'h2').focus();
                narrate(run.act ? 'Take one power with you into the Savage Lands.' : dialogue.tavern.reward);
            }
            showCardChoice(frame, (next, card) => {
                if (frame.mode === 'pitchCard' && card) {
                    update({...run, travel: [{...events.pitchColorOffer(card), regionalEvent: frame.regionalEvent}, ...remaining]});
                    return;
                }
                if (frame.mode === 'pitchColor' && card) {
                    const text = `${content.cardNames[frame.original]} became ${content.cardNames[card]}.`;
                    update({...next, travel: [{kind: 'regionalResult', id: frame.regionalEvent ?? 234, text, art: card}, ...remaining]});
                    document.getElementById('fab-regional-result-heading')?.focus();
                    return;
                }
                if (frame.regionalEvent && card) {
                    const name = content.cardNames[card] ?? card;
                    const text = frame.mode === 'remove' ? `${name} was removed from your deck.` : `You gained ${name}.`;
                    update({...next, travel: [{kind: 'regionalResult', id: frame.regionalEvent, text}, ...remaining]});
                    document.getElementById('fab-regional-result-heading')?.focus();
                } else {
                    update({...next, travel: remaining});
                }
            },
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
            const regional = frame.kind === 'regionalEvent';
            const info = regional ? events.regionalEvents[frame.id] : content.legacy.events[frame.id];
            if (regional) setupHeading(info.name);
            narrate((run.health <= 1 && info.lowHealthText) || info.text || info.name);
            const parent = choices();
            const options = regional ? [...info.choices(run), ['Leave', () => ({})]] : events.actions(run, frame);
            for (const [label, resolve, available = true, description] of options) {
                if (!available) continue;
                button(label, () => {
                    const {steps = [], feedback, ...changes} = resolve();
                    const followups = regional ? steps.map(step => ({...step, regionalEvent: frame.id})) : steps;
                    const result = feedback ?? (!regional && eventResourceOutcome(changes));
                    if (result) followups.unshift({kind: 'regionalResult', id: frame.id, ...result});
                    update({...run, ...changes, travel: [...followups, ...remaining]});
                    if (result) document.getElementById('fab-regional-result-heading')?.focus();
                }, parent, regional ? description : '');
            }
        }
    }

    function eventResourceOutcome(changes) {
        const keys = ['health', 'gold', 'rerolls'].filter(key => Object.hasOwn(changes, key));
        if (!keys.length) return null;
        const results = keys.map(key => {
            const delta = changes[key] - run[key];
            const unit = key === 'health' ? 'life' : key === 'rerolls' && Math.abs(delta) === 1 ? 'reroll' : key;
            return delta === 0 ? `No change to your ${unit}.` :
                `You ${delta > 0 ? 'gain' : 'lose'} ${Math.abs(delta)} ${unit}.`;
        });
        return {text: results.join(' ')};
    }

    function showFireOffers(opponent) {
        if (run.lastFireUsed) paragraph('The medic has used the last bandage.');
        const offers = events.lastFire(run, opponent);
        if (!offers.length) return;
        paragraph(run.market ? 'Camp supplies · These offers stay when you refresh the stock.' : 'Last fire · Camp supplies');
        const row = actionRow();
        for (const item of offers) {
            const buy = button(`Pay ${item.cost} gold ${item.id === 'medic' ? 'to' : 'for'} ${item.label}`, () =>
                update(events.buyAtFire(run, opponent, item.id)), row, item.description);
            if (run.gold < item.cost) {
                buy.dataset.unaffordable = '';
                buy.disabled = true;
            }
        }
    }

    function showMarket() {
        const id = run.market.id;
        const merchant = run.market.merchant && events.merchantAt(run, run.market.merchant);
        const cache = run.act === 'savage_lands' && id === 8 && (!merchant || run.round === 4);
        if (merchant && !cache) setupHeading(merchant.name);
        else paragraph(cache ? events.regionalEvents.hunters_supply.name : content.legacy.events[id].name);
        if (cache) {
            narrate(run.market.removing ? '“Leave it here. Someone on the next patrol will have a use for it.”'
                : 'The quartermaster opens a dented chest. “Take a look. If you need stitches, the healer’s in the next tent.”');
        } else if (merchant) {
            if (!run.market.removing) narrate(merchant.text);
        } else {
            narrate(id === 8 && run.market.removing ? dialogue.travel.marketReflection : content.legacy.events[id].text);
        }
        function marketUpdate(changes) {
            update({...run, ...changes});
        }
        if (run.market.removing) {
            paragraph(`Choose a card to remove for ${run.removePrice} gold.`);
            const parent = cardChoices();
            for (const card of new Set(run.deck)) cardButton(content.cardNames[card] || card, card, () =>
                update({...events.choose(run, {mode: 'remove'}, card), market: {...run.market, removing: false},
                    gold: run.gold - run.removePrice, removePrice: run.removePrice + 1}), parent);
            button(cache ? 'Back to supplies' : 'Back to market', () => marketUpdate({market: {...run.market, removing: false}}), actionRow());
            return;
        }
        if (merchant) showFireOffers();
        const parent = cardChoices();
        parent.classList.add('fab-run-market-stock');
        for (const card of run.market.stock) {
            if (!events.canCollect(run, card)) continue;
            if (merchant && (run.powers.includes(card) || run.inventory.includes(card))) continue;
            const price = events.shopPrice(run.market, card);
            const powerText = events.powerText(run, card);
            const sale = run.market.sale === card;
            const buy = cardButton(content.cardNames[card] || card, card, () => update(events.purchase(run, card)),
                parent, powerText || (content.gearSlots[card] ? 'Equips automatically when the slot is free.' : ''),
                sale ? `Sale · ${price} gold (was ${events.price(id, card)})` : `${price} gold`);
            if (sale) buy.classList.add('fab-run-sale');
        }
        const actions = actionRow();
        if (merchant) {
            const refresh = button(`Refresh stock · ${events.rerollCost} gold`, () => update(events.rerollMarket(run)), actions);
            if (run.gold < events.rerollCost) {
                refresh.dataset.unaffordable = '';
                refresh.disabled = true;
            }
        }
        const recovery = Math.max(0, Math.min(5, content.heroes[run.hero].startHealth - run.health));
        if (id === 8 && recovery > 0) button('Visit the healer', () => update(events.healAtMarket(run)),
            actions, `${run.healPrice} gold · Recover ${recovery} health`);
        if (id === 8 && run.deck.length > (merchant ? 1 : 0)) button('Remove a card', () => {
            if (run.gold < run.removePrice) throw new Error('You cannot afford to remove a card.');
            marketUpdate({market: {...run.market, removing: true}});
        }, actions, `${run.removePrice} gold`);
        button(cache ? 'Leave the cache' : 'Leave the market', () => update(events.leaveMarket(run)), actions);
    }

    function countCards(cards) {
        const counts = new Map();
        for (const card of cards) counts.set(card, (counts.get(card) || 0) + 1);
        return counts;
    }

    function formatCardList(cards) {
        return [...countCards(cards)].map(([card, count]) => {
            const name = content.cardNames[card] || card;
            return count > 1 ? `${count}× ${name}` : name;
        }).join(', ');
    }

    function openRunDialog(opener, title, inventory = false) {
        const dialog = document.createElement('dialog');
        dialog.className = 'fab-run-dialog';
        const close = document.createElement('button');
        close.type = 'button';
        close.autofocus = true;
        close.addEventListener('click', () => dialog.close());
        const body = document.createElement('div');
        body.className = 'fab-run-dialog-body';
        if (inventory) {
            dialog.classList.add('fab-inventory-dialog');
            dialog.setAttribute('aria-label', title);
            close.className = 'btn fab-inventory-close';
            close.setAttribute('aria-label', 'Close');
            const closeMark = document.createElement('span');
            closeMark.className = 'fab-inventory-close-mark';
            closeMark.setAttribute('aria-hidden', 'true');
            close.append(closeMark);
            const preview = document.createElement('img');
            preview.className = 'fab-inventory-preview';
            preview.alt = '';
            preview.hidden = true;
            dialog.append(body, close, preview);
            body.addEventListener('scroll', () => { preview.hidden = true; });
            opener.setAttribute('aria-expanded', 'true');
        } else {
            dialog.setAttribute('aria-labelledby', 'fab-run-dialog-title');
            setupHeading(title, dialog, 'h2').id = 'fab-run-dialog-title';
            close.textContent = 'Close';
            dialog.append(body, close);
        }
        dialog.addEventListener('close', () => {
            if (inventory) opener.setAttribute('aria-expanded', 'false');
            dialog.remove();
        });
        view.append(dialog);
        opener.focus();
        dialog.showModal();
        return body;
    }

    function inventorySection(parent, title, className) {
        const section = document.createElement('section');
        section.className = `fab-inventory-section ${className}`;
        if (title) setupHeading(title, section);
        else section.setAttribute('aria-label', 'Equipment');
        parent.append(section);
        return section;
    }

    function inventoryItem(parent, card, label, description = '', action = null, tile = false) {
        const item = action ? button(label, action, parent) : document.createElement('div');
        item.classList.add('fab-inventory-item');
        const image = document.createElement('img');
        image.src = `/TCGEngine/FaBSim/WebpImages/${card}.webp`;
        image.alt = '';
        image.loading = 'lazy';
        image.addEventListener('error', () => { image.style.visibility = 'hidden'; }, {once: true});
        item.replaceChildren(image);
        if (tile) {
            item.classList.add('fab-inventory-tile');
            item.setAttribute('aria-label', action && description ? `${label} · ${description}` : label);
            if (!action) image.alt = label;
            image.addEventListener('error', () => item.append(document.createTextNode(label)), {once: true});
        } else {
            const copy = document.createElement('span');
            const name = document.createElement('strong');
            name.textContent = label;
            copy.append(name);
            if (description) {
                const detail = document.createElement('small');
                detail.textContent = description;
                copy.append(detail);
            }
            item.append(copy);
        }
        if (!action) {
            parent.append(item);
            item.tabIndex = 0;
        }
        const preview = parent.closest('dialog').querySelector('.fab-inventory-preview');
        const showPreview = () => {
            if (!image.naturalWidth) return;
            preview.src = image.src;
            preview.hidden = false;
            const rect = item.getBoundingClientRect();
            window.PositionCardDetail(preview, rect.left + rect.width / 2, rect.top + rect.height / 2,
                preview.offsetWidth, preview.offsetHeight, item);
        };
        const hidePreview = () => { preview.hidden = true; };
        item.addEventListener('pointerenter', event => { if (event.pointerType !== 'touch') showPreview(); });
        item.addEventListener('pointerleave', hidePreview);
        item.addEventListener('focus', () => { if (item.matches(':focus-visible')) showPreview(); });
        item.addEventListener('blur', hidePreview);
        image.addEventListener('load', () => { if (item.matches(':hover, :focus-visible')) showPreview(); });
        return item;
    }

    function showRunCards(body) {
        body.closest('dialog').querySelector('.fab-inventory-preview').hidden = true;
        body.replaceChildren();
        const equipment = inventorySection(body, '', 'fab-inventory-equipment');
        if (run.battle) paragraph('Equipment can be changed between battles.', 'fab-inventory-muted', equipment);
        const equipped = [...run.gear];
        const entries = run.inventory.map((card, position) => {
            const index = equipped.indexOf(card);
            if (index >= 0) equipped.splice(index, 1);
            return {card, position, equipped: index >= 0, slot: content.gearSlots[card]};
        });
        const addGear = (parent, entry) => {
            const {card, position, slot} = entry;
            const verb = entry.equipped ? 'Unequip' : 'Equip';
            const action = run.battle ? null : () => {
                let gear;
                if (entry.equipped) {
                    gear = [...run.gear];
                    gear.splice(gear.indexOf(card), 1);
                } else gear = events.equipGear(run.gear, card);
                saveRun({...run, gear});
                showRunCards(body);
                const replacement = body.querySelector(`[data-inventory-position="${position}"]`);
                replacement.disabled = false;
                replacement.focus();
            };
            inventoryItem(parent, card, content.cardNames[card] || card, action ? `${verb} · ${slot}` : slot, action, true)
                .dataset.inventoryPosition = position;
        };
        const slots = document.createElement('div');
        slots.className = 'fab-inventory-slots';
        equipment.append(slots);
        function addSlot(label, area, entry) {
            const cell = document.createElement('div');
            cell.className = 'fab-inventory-slot';
            cell.dataset.slot = area;
            cell.setAttribute('role', 'group');
            cell.setAttribute('aria-label', entry ? label : `${label}, empty`);
            slots.append(cell);
            if (entry) addGear(cell, entry);
            else cell.classList.add('fab-inventory-empty-slot');
        }
        const worn = entries.filter(entry => entry.equipped);
        const addArmor = slot => addSlot(slot, slot.toLowerCase(), worn.find(entry => entry.slot === slot));
        const twoHanded = worn.find(entry => entry.slot === 'Two hands');
        const weapons = worn.filter(entry => entry.slot === 'Hand');
        const offHand = worn.find(entry => entry.slot === 'Off-Hand');
        addArmor('Head');
        if (twoHanded) addSlot('Two hands', 'two-hands', twoHanded);
        else addSlot('Weapon', 'weapon', weapons[0]);
        addArmor('Chest');
        addArmor('Arms');
        addArmor('Legs');
        if (!twoHanded) addSlot(weapons[1] ? 'Second weapon' : 'Off-hand', 'off-hand', weapons[1] || offHand);
        setupHeading('Inventory', equipment, 'h4');
        const inventory = document.createElement('div');
        inventory.className = 'fab-inventory-tiles';
        equipment.append(inventory);
        const spare = entries.filter(entry => !entry.equipped);
        for (const entry of spare) addGear(inventory, entry);
        if (!spare.length) paragraph('No spare equipment', 'fab-inventory-muted', equipment);

        const cardSections = document.createElement('div');
        cardSections.className = 'fab-inventory-card-sections';
        body.append(cardSections);
        const powers = inventorySection(cardSections, 'Powers', 'fab-inventory-powers');
        const powerList = document.createElement('div');
        powers.append(powerList);
        for (const [id, count] of countCards(run.powers)) {
            const name = content.cardNames[id] || id;
            inventoryItem(powerList, id, count > 1 ? `${name} ×${count}` : name, events.powerText(run, id));
        }
        if (!run.powers.length) paragraph('No powers collected', 'fab-inventory-muted', powers);

        const deck = inventorySection(cardSections, `Deck · ${run.deck.length} cards`, 'fab-inventory-deck');
        const list = document.createElement('ul');
        list.className = 'fab-inventory-tiles';
        deck.append(list);
        const cards = [...countCards(run.deck)].sort(([a], [b]) =>
            (content.cardNames[a] || a).localeCompare(content.cardNames[b] || b));
        for (const [card, count] of cards) {
            const row = document.createElement('li');
            list.append(row);
            const name = content.cardNames[card] || card;
            const tile = inventoryItem(row, card, name, '', null, true);
            if (count > 1) {
                tile.dataset.copies = count;
                const stackLabel = `${name}, ${count} copies`;
                tile.setAttribute('aria-label', stackLabel);
                tile.querySelector('img').alt = stackLabel;
                const badge = document.createElement('span');
                badge.className = 'fab-inventory-copy-count';
                badge.setAttribute('aria-hidden', 'true');
                badge.textContent = `×${count}`;
                tile.append(badge);
            }
        }
        if (!cards.length) paragraph('Empty deck', 'fab-inventory-muted', deck);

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
                counter.setAttribute('aria-expanded', 'false');
                counter.addEventListener('click', () => {
                    if (!pending) showRunCards(openRunDialog(counter, 'Your deck, equipment, and powers', true));
                });
            } else {
                counter.setAttribute('role', 'img');
            }
            counter.setAttribute('aria-label', `${label}: ${total}`);
            counter.title = label;
            if (type === 'cards') {
                const backpack = document.createElement('span');
                backpack.className = 'fab-run-backpack';
                backpack.setAttribute('aria-hidden', 'true');
                counter.append(backpack, String(total));
            } else counter.textContent = total;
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

    function showWorldMap() {
        const header = document.createElement('div');
        header.className = 'fab-run-header';
        showRunStats(header);
        showAbandonButton(header);
        view.append(header);
        const heading = setupHeading('World of Rathe', view, 'h2');
        heading.id = 'fab-world-heading';

        const {location, completed} = run.world;
        const regions = Object.entries(worldContent.regions);
        const canTravel = (id, region) => Boolean(region.act) && !completed.includes(id);
        paragraph(`Current location · ${worldContent.regions[location].name}`, 'fab-run-world-location');
        if (run.finalOpponent) narrate(dialogue.combat[run.finalOpponent]?.victory);
        paragraph(regions.some(([id, region]) => canTravel(id, region))
            ? 'Choose your next destination.' : 'You’ve completed every available act.');

        const map = document.createElement('div');
        map.className = 'fab-run-world-map';
        map.setAttribute('role', 'group');
        map.setAttribute('aria-labelledby', heading.id);
        view.append(map);
        for (const [id, region] of regions) {
            if (!region.labelBox) continue;
            const cleared = completed.includes(id);
            const available = canTravel(id, region);
            const hotspot = button('', () => {
                if (!available) {
                    status.textContent = cleared ? `You’ve completed ${region.name}.` : `${region.name} is not yet available.`;
                    return;
                }
                const act = region.legacyAct ?? region.act;
                const actArrival = Boolean(act.intro);
                update({...run, act: id, actArrival, world: {...run.world, location: id}, round: 0, ...regionalOffers(act), routeHistory: {},
                    finalOpponent: null, openingTravelDone: false, regionalHistory: {}, regionalHunts: {}, scouted: false, washedScent: false});
                document.getElementById(actArrival ? 'fab-act-arrival-heading' : 'fab-route-heading')?.focus();
            }, map);
            hotspot.className = 'fab-run-world-hotspot';
            hotspot.dataset.state = available ? 'available' : cleared ? 'completed' : 'locked';
            hotspot.style.left = region.x + '%';
            hotspot.style.top = region.y + '%';
            hotspot.style.width = region.labelBox[0] + '%';
            hotspot.style.height = region.labelBox[1] + '%';
            hotspot.setAttribute('aria-label', available ? `Travel to ${region.name}`
                : `${region.name}, ${cleared ? 'act completed' : 'unavailable'}`);
        }
        const region = worldContent.regions[location];
        const pin = document.createElement('span');
        pin.className = 'fab-run-world-pin';
        if (region.labelBox) pin.classList.add('fab-run-world-pin-above-label');
        pin.style.left = region.x + '%';
        pin.style.top = region.y + '%';
        pin.setAttribute('role', 'img');
        pin.setAttribute('aria-current', 'location');
        pin.setAttribute('aria-label', `Current location: ${region.name}`);
        pin.textContent = '✕';
        map.append(pin);
    }

    function showStoryPanel(title, headingId, {image, alt, card}, renderStory) {
        const panel = document.createElement('section');
        panel.className = 'fab-run-act-arrival';
        panel.setAttribute('aria-labelledby', headingId);
        setupHeading(title, panel, 'h2').id = headingId;

        if (card || image) {
            const artwork = document.createElement('img');
            artwork.src = card ? `/TCGEngine/FaBSim/concat/${card}.webp` : image;
            artwork.alt = alt;
            if (card) {
                const crop = document.createElement('div');
                crop.className = 'fab-run-card-scene';
                crop.append(artwork);
                panel.append(crop);
            } else {
                panel.append(artwork);
            }
        }

        const story = document.createElement('div');
        story.className = 'fab-run-map-story';
        renderStory(story);
        panel.append(story);
        view.append(panel);
    }

    function showActArrival(act) {
        showStoryPanel(act.title, 'fab-act-arrival-heading', act.intro, story => {
            paragraph(act.intro.text, 'fab-run-dialogue', story);
            button('Continue to map', () => {
                update({...run, actArrival: false});
                document.getElementById('fab-route-heading')?.focus();
            }, story);
        });
    }

    function showRegionalResult(frame, remaining) {
        const event = events.regionalEvents[frame.id] ?? content.legacy.events[frame.id];
        const {art = event.art} = frame;
        const toMap = remaining.every(isRegionalMapStop);
        showStoryPanel(event.name, 'fab-regional-result-heading', {card: art, alt: ''}, story => {
            paragraph(frame.scouting ? event.scoutingResult : frame.text, 'fab-run-dialogue', story);
            button(toMap ? 'Continue to map' : 'Continue', () => {
                update({...run, travel: remaining});
                if (toMap) document.getElementById('fab-route-heading')?.focus();
            }, story);
        });
    }

    function showRouteMap() {
        const act = activeAct();
        const rounds = activeRounds();
        const map = document.createElement('div');
        map.className = 'fab-run-map';
        if (act?.background) map.style.backgroundImage = `url("${act.background}")`;
        map.setAttribute('role', 'group');
        map.setAttribute('aria-labelledby', 'fab-route-heading');
        view.append(map);

        const header = document.createElement('div');
        header.className = 'fab-run-map-header';
        showRunStats(header);
        const location = document.createElement('div');
        location.className = 'fab-run-location';
        const heading = setupHeading(act?.title ?? (run.campaign ? 'Solana Frontier' : 'Act I · Solana Frontier'), location, 'h2');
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
        const pendingEvents = run.travel.find(stop => stop.kind === 'regionalCrossroads')?.ids ?? [];
        const huntAvailable = run.travel.some(stop => stop.kind === 'regionalDetour');
        const stages = run.route.flatMap((ids, round) => {
            const active = round === run.round;
            const combat = {ids, round, kind: 'combat', available: active ? ids : [], visited: run.routeHistory?.[round]};
            const stops = act?.travel?.[round];
            const rows = [];
            if (events.merchantAt(run, round)) {
                rows.push({ids: ['shop'], round, kind: 'merchant', available: active ? ['shop'] : []});
            }
            if (stops?.length) {
                const available = !active ? [] : round === 0 ? (run.openingTravelDone ? [] : stops) : pendingEvents;
                rows.push({ids: stops, round, kind: 'event', available, visited: run.regionalHistory?.[round]});
            }
            if (act?.detours?.[round]) {
                const hunts = run.huntRoute[round];
                rows.push({ids: hunts, round, kind: 'hunt', available: active && huntAvailable ? hunts : [], visited: run.regionalHunts?.[round]});
            }
            return [...rows, combat];
        });
        if (stages.length > 8) field.style.minHeight = `calc(${stages.length} * var(--route-row-height, 62px))`;
        // The boss sits directly above the final hunt label, even on short screens.
        const bossGap = stages.at(-2)?.kind === 'hunt' ? 1.2 : 0;
        const rows = stages.map(({ids, round, kind, available, visited}, row) => ids.map((id, index) => ({
            id,
            round,
            kind,
            active: available.includes(id),
            x: kind === 'hunt' ? 15 + 70 * index / Math.max(1, ids.length - 1)
                : ids.length === 1 ? 50 : 30 + 40 * index / (ids.length - 1) + (row % 2 ? 4 : -4),
            y: stages.length === 1 ? 50 : row === stages.length - 1 ? 9 : 91 - 82 * row / (stages.length - 1 + bossGap),
            visited: visited === id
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

        for (const nodes of rows) {
            if (nodes[0].kind === 'hunt') {
                const label = document.createElement('span');
                label.className = 'fab-run-hunt-label';
                label.textContent = 'Optional hunt';
                label.style.top = nodes[0].y + '%';
                label.setAttribute('aria-hidden', 'true');
                field.append(label);
            }
            for (const {id, round, kind, x, y, visited, active} of nodes) {
                if (kind === 'merchant') {
                    const merchant = events.merchantAt(run, round);
                    const marker = active
                        ? button('Shop', () => update({...run, market: events.merchantMarket(run)}), field)
                        : field.appendChild(document.createElement('span'));
                    marker.className = 'fab-run-map-marker';
                    marker.dataset.kind = kind;
                    marker.dataset.state = active ? 'available' : round < run.round ? 'passed' : 'ahead';
                    marker.style.left = x + '%';
                    marker.style.top = y + '%';
                    if (!active) {
                        marker.setAttribute('role', 'img');
                        marker.textContent = 'Shop';
                    }
                    marker.title = `${merchant.name} · Round ${round + 1}`;
                    marker.setAttribute('aria-label', 'Shop · ' + marker.title);
                    continue;
                }
                const isEvent = kind === 'event';
                const opponent = isEvent ? events.regionalEvents[id] : kind === 'hunt' ? act.detours[round][id] : rounds[round][id];
                const detail = isEvent ? 'Optional travel event'
                    : `${opponent.name} · ${opponent.health} life${opponent.gold ? ` · ${opponent.gold} gold on victory` : ''}`;
                const marker = active
                    ? button('', () => isEvent ? visitRegionalEvent(id) : act ? previewEncounter(id) : startEncounter(id), field)
                    : field.appendChild(document.createElement('span'));
                marker.className = 'fab-run-map-marker';
                marker.dataset.kind = kind;
                marker.dataset.state = active ? 'available' : visited ? 'visited'
                    : round < run.round || (act && round === run.round) ? 'passed' : 'ahead';
                marker.style.left = x + '%';
                marker.style.top = y + '%';
                if (active) {
                    marker.setAttribute('aria-label', isEvent ? opponent.name
                        : `${kind === 'hunt' ? 'Optional hunt: ' : ''}${opponent.route}: ${opponent.name}, ${opponent.health} life${opponent.gold ? `, ${opponent.gold} gold on victory` : ''}`);
                } else {
                    const outcome = isEvent ? 'Visited' : 'Defeated';
                    marker.title = opponent.name + (visited ? ` · ${outcome}` : '');
                    const label = isEvent ? 'Travel event' : kind === 'hunt' ? 'Optional hunt' : `Encounter ${round + 1}`;
                    marker.setAttribute('aria-label', `${label}: ${opponent.name}${visited ? `, ${outcome.toLowerCase()}` : ''}`);
                    marker.setAttribute('role', 'img');
                }
                const icon = document.createElement('span');
                icon.setAttribute('aria-hidden', 'true');
                icon.textContent = visited ? '✓' : isEvent ? '✦' : kind === 'combat' && round === rounds.length - 1 ? '♛' : '⚔';
                marker.append(icon);
                if (active && !isEvent) {
                    const portrait = document.createElement('img');
                    portrait.alt = '';
                    portrait.hidden = true;
                    portrait.addEventListener('load', () => {
                        icon.hidden = true;
                        portrait.hidden = false;
                    }, {once: true});
                    portrait.src = `/TCGEngine/FaBSim/concat/${id}.webp`;
                    marker.append(portrait);
                }
                if (active || act) {
                    const tooltip = document.createElement('div');
                    tooltip.className = 'fab-run-map-tooltip';
                    tooltip.setAttribute('aria-hidden', 'true');
                    if (y < 28) tooltip.classList.add('fab-run-map-tooltip-below');
                    tooltip.style.setProperty('--node-x', x + '%');
                    tooltip.style.top = y + '%';
                    const title = document.createElement('strong');
                    title.textContent = isEvent ? opponent.name : kind === 'hunt' ? 'Optional hunt · ' + opponent.route : opponent.route;
                    tooltip.append(title, !active && visited ? (isEvent ? 'Visited' : 'Defeated') : detail);
                    if (active && kind === 'combat' && round === 0 && run.scouted && opponent.threat) {
                        const note = document.createElement('span');
                        note.className = 'fab-run-map-scouting-note';
                        note.id = `fab-route-scouting-${id}`;
                        note.textContent = opponent.threat;
                        tooltip.append(note);
                        marker.setAttribute('aria-describedby', note.id);
                    }
                    field.append(tooltip);
                }
            }
        }
        const roundStory = (act?.story ?? dialogue.route)[run.round];
        if (roundStory) {
            const story = document.createElement('div');
            story.className = 'fab-run-map-story';
            map.append(story);
            paragraph(roundStory, 'fab-run-dialogue', story);
        }
    }

    function showEncounterPreview() {
        const id = run.encounterPreview;
        const opponent = encounterInfo(id);
        setupHeading(opponent.name).id = 'fab-encounter-heading';
        if (run.act) {
            paragraph(`${opponent.health} life${opponent.gold ? ` · ${opponent.gold} gold on victory` : ''}`);
            narrate(opponent.dialogue?.intro ?? dialogue.combat[id]?.intro);
            if (dialogue.combat[id]?.tip) paragraph(dialogue.combat[id].tip);
            if (opponent.threat) paragraph(opponent.threat);
            const rations = activeAct()?.recoveryAfterRound?.[run.round + 1];
            if (run.campaign && rations && activeRounds()[run.round][id]) {
                paragraph(`Trail rations restore ${rations} life on victory, capped at your starting life total.`);
            }
            if (activeAct()?.detours?.[run.round]?.[id]) {
                paragraph('Optional hunt · You can skip this fight. Winning won’t advance the round.');
                paragraph(opponent.reward ? `Victory reward · ${content.cardNames[opponent.reward]}` : 'Victory reward · A rare power');
            }
            if (['rogue001', 'rogue004'].includes(id) && run.washedScent) {
                paragraph(`Washing off your scent at Bloodroot Ford weakens the ${id === 'rogue004' ? 'Brawnhide' : 'Woottonhog'}’s first attack by 2.`);
            }
            const prize = content.legacy.powers[opponent.reward];
            if (prize) paragraph(prize.text);
        }
        if (!run.act) narrate(dialogue.combat[id]?.intro);
        if (!run.campaign && id === 'rogue040') showFireOffers(id);
        const actions = actionRow();
        button('Play Encounter', () => startEncounter(id), actions);
        button('Back', () => {
            update({...run, encounterPreview: null});
            document.getElementById('fab-route-heading')?.focus();
        }, actions);
    }

    function render() {
        window.HideCardDetail?.(true);
        view.classList.remove('fab-setup');
        view.replaceChildren();
        if (!run) return showSetup();
        const {battle, rewardFrame, market, travel, encounterPreview} = run;
        const paused = contentPackPaused();
        const result = run.result || (!worldContent && run.world && !paused ? 'won' : '');
        if (worldContent && run.world && !run.act && !result) {
            showWorldMap();
            return;
        }
        const arrivalAct = run.actArrival && !travel[0]?.openingReward ? activeAct() : null;
        const mapTravel = !travel.length || (run.act && travel.every(isRegionalMapStop));
        const showingMap = !paused && !arrivalAct && !run.archiveFight && !result && !battle && !rewardFrame && !market && mapTravel
            && !(encounterPreview && (run.act || testMode));
        if (showingMap) {
            showRouteMap();
            return;
        }
        const header = document.createElement('div');
        header.className = 'fab-run-header';
        if (run.deck) showRunStats(header);
        if (!result) showAbandonButton(header);
        view.append(header);
        if (result) {
            if (result === 'won') narrate(dialogue.combat[run.finalOpponent]?.victory);
            paragraph(result === 'won' ? 'Run complete. You won the final encounter.' : 'Run ended in defeat.');
            if (result === 'won' && !worldContent && run.finalOpponent === 'rogue008' && !run.archiveFight) {
                narrate(dialogue.tavern.ending);
            }
            button('New run', showNewRun);
            return;
        }
        if (paused) return paragraph('This run is paused until Content Pack 1 is enabled.');
        if (arrivalAct) return showActArrival(arrivalAct);
        if (run.archiveFight) paragraph('Legacy encounter');
        if (battle) {
            const opponent = encounterInfo(battle.opponent);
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
            if (run?.battle && !pending && !contentPackPaused()) await checkBattle(true);
        } catch (error) {
            status.textContent = error.message;
        }
    }

    function initializeTestTools() {
        const summary = devTools.querySelector('summary');
        const picker = devTools.querySelector('select');
        const exit = devTools.querySelector('#fab-run-exit-test');
        const presets = [];
        const frontier = worldContent ? {world: {location: worldContent.start, completed: []}} : {result: 'won'};
        const lastRound = content.rounds.length - 1;
        const checkpoints = [['After defeating Ira', {...frontier, round: lastRound,
            finalOpponent: Object.keys(content.rounds[lastRound])[0]}]];
        const regionPresets = [];

        function addGroup(label, entries) {
            const group = document.createElement('optgroup');
            group.label = label;
            for (const [title, state] of entries) {
                group.append(new Option(title, String(presets.length)));
                presets.push(state);
            }
            picker.append(group);
        }

        function encounterPresets(rounds, state = {}) {
            const route = rounds.map(Object.keys);
            return rounds.flatMap((row, round) => Object.entries(row).map(([id, opponent]) =>
                [`Round ${round + 1} · ${opponent.name}`, {...state, route, round, encounterPreview: id}]));
        }

        for (const [id, {name, act}] of Object.entries(worldContent?.regions ?? {})) {
            if (!act) continue;
            const state = {act: id, campaign: id};
            const route = act.rounds.map(Object.keys);
            if (act.intro) checkpoints.push([`${name} arrival`, {...state, route, actArrival: true}]);
            checkpoints.push([`${name} route map`, {...state, route}]);
            regionPresets.push([act.title, encounterPresets(act.rounds, state)]);
            if (act.detours) {
                regionPresets.push([`${name} optional hunts`, Object.entries(act.detours).flatMap(([round, hunts]) =>
                    Object.entries(hunts).map(([id, enemy]) =>
                        [enemy.name, {...state, route, round: Number(round), encounterPreview: id}]))]);
            }
            if (act.travel) {
                regionPresets.push([`${name} travel events`, act.travel.flatMap((stops, round) => stops.map(id =>
                    [events.regionalEvents[id].name, {...state, route, round, openingTravelDone: true,
                        travel: [{kind: 'regionalEvent', id}]}]))]);
            }
        }
        addGroup('Campaign checkpoints', checkpoints);
        addGroup('Act I · Solana Frontier', [
            ...encounterPresets(content.rounds),
            [`Optional cave · ${content.cave.enemy.name}`, {round: content.cave.round, encounterPreview: content.cave.id}]
        ]);
        for (const [label, entries] of regionPresets) addGroup(label, entries);
        addGroup('Legacy encounters', Object.entries(content.archive).map(([id, opponent]) =>
            [opponent.name, {archiveFight: id, encounterPreview: id}]));

        function updateControls() {
            summary.textContent = testMode ? 'Local test tools · Test run active' : 'Local test tools';
            exit.hidden = !testMode;
        }

        devTools.querySelector('form').addEventListener('submit', event => {
            event.preventDefault();
            if (pending) return;
            const fixture = createRun('fai', 'travelling_duo');
            fixture.deck.push(...content.heroes.fai.rewards.slice(0, 6));
            sessionStorage.setItem(testSaveKey, JSON.stringify({...fixture, health: 18, gold: 15,
                powers: ['rogue603', 'rogue609'], ...presets[picker.value]}));
            testMode = true;
            status.textContent = '';
            updateControls();
            refresh();
        });
        exit.addEventListener('click', () => {
            if (pending) return;
            sessionStorage.removeItem(testSaveKey);
            testMode = false;
            status.textContent = '';
            updateControls();
            refresh();
            summary.focus();
        });
        devTools.open = testMode;
        devTools.hidden = false;
        updateControls();
    }

    if (devTools) initializeTestTools();
    window.addEventListener('keydown', event => {
        if (event.key === 'Escape') window.HideCardDetail(true);
    });
    window.addEventListener('pageshow', refresh);
    window.addEventListener('storage', event => {
        if (!testMode && event.key === saveKey) refresh();
    });
})();
