import materialEntry from './material-entry';
import siteFields from './site-fields';

export default function setupMaterialRequirementForm() {
    const form = document.getElementById('material-requirement-form');
    if (!form) return;

    siteFields(form);
    materialEntry(form, {
        quantityKey: 'required_quantity',
        inputKeys: [
            'id', 'material_type_id', 'material_variant_id', 'material_specification_id', 'material_grade_id',
            'specification_text', 'brand_master_id', 'required_quantity', 'unit_master_id', 'remarks',
        ],
    });
}
