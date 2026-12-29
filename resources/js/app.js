import Alpine from 'alpinejs';
import registerProductSelector from './product-selector';
import './mobile';

window.Alpine = Alpine;

/*
|--------------------------------------------------------------------------
| Ravion ERP Alpine Components
|--------------------------------------------------------------------------
*/

registerProductSelector(Alpine);

Alpine.start();
