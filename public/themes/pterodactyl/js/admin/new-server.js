// Copyright (c) 2015 - 2017 Dane Everitt <dane@daneeveritt.com>
//
// Permission is hereby granted, free of charge, to any person obtaining a copy
// of this software and associated documentation files (the "Software"), to deal
// in the Software without restriction, including without limitation the rights
// to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
// copies of the Software, and to permit persons to whom the Software is
// furnished to do so, subject to the following conditions:
//
// The above copyright notice and this permission notice shall be included in all
// copies or substantial portions of the Software.
//
// THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
// IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
// FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
// AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
// LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
// OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
// SOFTWARE.
$(function () {
    const data = window.Pterodactyl;
    const previous = window.nodeaevorProvisioningInput || {};
    const node = $('#pNodeId');
    const primary = $('#pAllocation');
    const additional = $('#pAllocationAdditional');
    const nest = $('#pNestId');
    const egg = $('#pEggId');
    const image = $('#pDefaultContainer');
    const startup = $('#pStartup');
    const owner = $('#pUserId');
    const variables = $('#appendVariablesTo');

    function validId(value) {
        return /^[1-9][0-9]*$/.test(String(value)) ? String(value) : null;
    }

    function options(field, entries, blank) {
        field.empty();
        if (blank) field.append(new Option('', ''));
        entries.forEach(entry => field.append(new Option(entry.text, entry.id)));
        field.prop('disabled', entries.length === 0);
    }

    function ports() {
        return data.nodeData.find(item => String(item.id) === node.val())?.allocations || [];
    }

    function refreshAdditional(selected) {
        const choices = ports().filter(port => String(port.id) !== primary.val());
        const allowed = new Set(choices.map(port => String(port.id)));
        options(additional, choices, false);
        additional.val(selected.filter(id => allowed.has(id))).trigger('change');
    }

    function refreshNode(selected, extra) {
        const choices = ports();
        options(primary, choices, true);
        primary.val(selected && choices.some(port => String(port.id) === selected) ? selected : '');
        primary.trigger('change.select2');
        refreshAdditional(extra);
        $('#na-allocation-status').text(choices.length
            ? 'The primary address and port for this server.'
            : 'No free allocations on this node. Add an allocation or select another node.');
    }

    function refreshEgg(restore) {
        const selected = data.nests[nest.val()]?.eggs?.[egg.val()];
        const sameEgg = restore && validId(previous.egg_id) === egg.val();
        image.empty();
        Object.entries(selected?.docker_images || {}).forEach(([name, value]) => {
            image.append(new Option(name + ' (' + value + ')', value));
        });
        if (sameEgg && Array.from(image[0].options).some(option => option.value === previous.image)) {
            image.val(previous.image);
        }
        startup.val(sameEgg && typeof previous.startup === 'string' ? previous.startup : selected?.startup || '');
        variables.empty();
        (selected?.variables || []).forEach(variable => {
            const id = 'var_ref_' + variable.id;
            const key = variable.env_variable;
            const value = sameEgg && previous.environment && Object.hasOwn(previous.environment, key)
                ? previous.environment[key] : variable.default_value;
            const group = $('<div>', { class: 'form-group col-sm-6' }).appendTo(variables);
            $('<label>', { for: id, class: 'control-label' }).text(variable.name).appendTo(group);
            $('<input>', {
                type: 'text', id, autocomplete: 'off', name: 'environment[' + key + ']', class: 'form-control',
            }).val(typeof value === 'string' ? value : '').appendTo(group);
            $('<p>', { class: 'text-muted small' }).text(variable.description)
                .append($('<br>'), $('<code>').text('{{' + key + '}}')).appendTo(group);
        });
    }

    function refreshNest(restore) {
        const eggs = Object.values(data.nests[nest.val()]?.eggs || {});
        options(egg, eggs.map(item => ({ id: item.id, text: item.name })), false);
        const previousEgg = validId(previous.egg_id);
        if (restore && eggs.some(item => String(item.id) === previousEgg)) egg.val(previousEgg);
        egg.trigger('change.select2');
        refreshEgg(restore);
    }

    owner.select2({
        placeholder: 'Search by email',
        minimumInputLength: 2,
        ajax: {
            url: owner.data('search-url'),
            dataType: 'json',
            delay: 250,
            data: params => ({ filter: { email: params.term }, page: params.page }),
            processResults: records => ({ results: records.map(user => ({ id: user.id, text: user.email })) }),
            cache: true,
        },
    });
    node.select2();
    primary.select2({ placeholder: 'Select a primary allocation' });
    additional.select2({ placeholder: 'Select additional allocations' });
    nest.select2();
    egg.select2({ placeholder: 'Select an egg' });

    const previousNode = validId(previous.node_id);
    if (data.nodeData.some(item => String(item.id) === previousNode)) node.val(previousNode).trigger('change.select2');
    refreshNode(validId(previous.allocation_id), Array.isArray(previous.allocation_additional)
        ? previous.allocation_additional.map(validId).filter(Boolean) : []);
    const previousNest = validId(previous.nest_id);
    if (Object.hasOwn(data.nests, previousNest)) nest.val(previousNest).trigger('change.select2');
    refreshNest(true);

    node.on('change', () => refreshNode(null, []));
    primary.on('change', () => refreshAdditional(additional.val() || []));
    nest.on('change', () => refreshNest(false));
    egg.on('change', () => refreshEgg(false));
});
