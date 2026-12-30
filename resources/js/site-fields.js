/** Place dropdowns (block, floor, unit, room, sub-space) that offer only what belongs to the choices above them. */
export default function siteFields(form) {
    const project = form.querySelector('[name="project_id"]');
    const selects = [...form.querySelectorAll('[data-site-field]')].map(select => ({
        select,
        placeholder: select.options[0].text,
        options: [...select.options].filter(option => option.value),
    }));

    /** An option fits when it belongs to the project and to every place that is chosen above it. */
    const fits = ({ dataset }) => dataset.project === project.value && selects.every(({ select }) => {
        const parent = dataset[select.dataset.siteField];
        return !parent || !select.value || parent === select.value;
    });

    function refresh() {
        selects.forEach(({ select, placeholder, options }) => {
            const chosen = select.value;
            const own = options.filter(fits);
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
