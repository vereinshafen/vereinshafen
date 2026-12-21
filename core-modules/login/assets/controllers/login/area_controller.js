import { Controller } from '@hotwired/stimulus';

/** Shows the area field only for a role that holds a right with areas; otherwise the grant is for everywhere. */
export default class extends Controller {
    static targets = ['role', 'area', 'areaField'];

    connect() {
        this.toggle();
    }

    toggle() {
        const needs = this.roleTarget.selectedOptions[0]?.hasAttribute('data-needs-area') ?? false;
        this.areaFieldTarget.hidden = !needs;
        if (!needs) {
            this.areaTarget.value = '';
        }
    }
}
