import Alpine from 'alpinejs';
import registerProductSelector from './product-selector';
import setupMaterialRequirementForm from './material-requirement-form';
import setupMaterialReceivedForm from './material-received-form';
import setupMaterialDispatchForm from './material-dispatch-form';
import setupMaterialConsumedForm from './material-consumed-form';
import setupWorkDoneForm from './work-done-form';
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
setupMaterialReceivedForm();
setupMaterialDispatchForm();
setupMaterialConsumedForm();
setupWorkDoneForm();
setupProductPages();
