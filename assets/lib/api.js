/**
 * Sends a POST to Symfony and reads the JSON answer.
 * Always resolves to { ok, message, … }: the caller only has one case to handle.
 */
export async function post(url, data) {
    try {
        const response = await fetch(url, {
            method: 'POST',
            headers: { Accept: 'application/json' },
            body: data instanceof FormData ? data : new URLSearchParams(data),
        });
        // Redirected to the login page: the session has expired
        if (response.redirected) return { ok: false, message: 'Votre session a expiré. Rechargez la page.' };
        if (response.status === 403) return { ok: false, message: 'Vous n\'avez pas le droit de faire cette action.' };

        return await response.json();
    } catch {
        return { ok: false, message: 'Le serveur ne répond pas. Réessayez dans un instant.' };
    }
}
