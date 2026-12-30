import Alpine from 'alpinejs';
import registerProductSelector from './product-selector';
import setupMaterialRequirementForm from './material-requirement-form';
import setupProductPages from './product-options-panel';
import './mobile';

window.Alpine = Alpine;

/*
|--------------------------------------------------------------------------
| Ravion ERP Alpine Components
|--------------------------------------------------------------------------
*/

registerProductSelector(Alpine);

Alpine.start();

setupMaterialRequirementForm();
setupProductPages();
