/** Block, floor and unit dropdowns that offer only what belongs to the chosen project, block and floor. */
export default function siteFields(form) {
    const project = form.querySelector('[name="project_id"]');
    const selects = [...form.querySelectorAll('[data-site-field]')].map(select => ({
        select,
        placeholder: select.options[0].text,
        options: [...select.options].filter(option => option.value),
    }));
    const field = name => selects.find(({ select }) => select.dataset.siteField === name)?.select;

    function refresh() {
        const block = field('block');
        const floor = field('floor');

        selects.forEach(({ select, placeholder, options }) => {
            const chosen = select.value;
            const own = options.filter(({ dataset }) => dataset.project === project.value
                && (!dataset.block || !block?.value || dataset.block === block.value)
                && (!dataset.floor || !floor?.value || dataset.floor === floor.value));
            select.replaceChildren(new Option(placeholder, ''), ...own);
            select.value = own.some(option => option.value === chosen) ? chosen : '';
            select.disabled = own.length === 0;
            select.closest('label').hidden = own.length === 0;
        });
    }

    project.addEventListener('change', refresh);
    selects.forEach(({ select }) => select.addEventListener('change', refresh));
    refresh();
}
