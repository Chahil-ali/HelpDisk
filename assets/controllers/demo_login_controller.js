import { Controller } from '@hotwired/stimulus';

/** Login page, dev mode only: one click fills the form and logs in with a demo account. */
export default class extends Controller {
    static targets = ['form', 'email', 'password'];

    login({ params }) {
        this.emailTarget.value = params.email;
        this.passwordTarget.value = 'password';
        this.formTarget.requestSubmit();
    }
}
