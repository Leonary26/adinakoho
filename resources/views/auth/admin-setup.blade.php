<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Configuration administrateur</title>
    <style>
        body { background:#101315; color:#f4f4f5; font:16px system-ui,sans-serif; margin:0; }
        main { max-width:640px; margin:5vh auto; padding:24px; }
        section { background:#181b1e; border:1px solid #34383c; border-radius:16px; padding:24px; margin:18px 0; }
        label { display:block; margin:14px 0 6px; }
        input { box-sizing:border-box; width:100%; border:1px solid #555; border-radius:8px; background:#0b0d0f; color:white; padding:12px; }
        button { margin-top:18px; padding:12px 18px; border:0; border-radius:8px; background:#dc2626; color:white; font-weight:bold; cursor:pointer; }
        #result { white-space:pre-wrap; }
    </style>
</head>
<body>
<main>
    <h1>Configuration temporaire de l’administration</h1>
    <p>Cette page n’agit que sur demande. Elle permet de créer le premier administrateur ou de réinitialiser le mot de passe d’un administrateur existant.</p>
    <section>
        <label for="setup-token">Secret temporaire</label>
        <input id="setup-token" type="password" autocomplete="off" required>
        <p>Le secret est envoyé dans un en-tête HTTPS et n’est pas inclus dans l’URL ou les journaux applicatifs.</p>
    </section>
    <section>
        <h2>Créer le premier administrateur</h2>
        <form data-action="create">
            <label>Nom<input name="name" autocomplete="name" required maxlength="120"></label>
            <label>E-mail<input name="email" type="email" autocomplete="username" required maxlength="255"></label>
            <label>Mot de passe<input name="password" type="password" autocomplete="new-password" required minlength="12"></label>
            <label>Confirmer le mot de passe<input name="password_confirmation" type="password" autocomplete="new-password" required minlength="12"></label>
            <button type="submit">Créer si aucun administrateur n’existe</button>
        </form>
    </section>
    <section>
        <h2>Réinitialiser un mot de passe</h2>
        <form data-action="reset">
            <label>E-mail exact de l’administrateur existant<input name="email" type="email" autocomplete="username" required maxlength="255"></label>
            <label>Nouveau mot de passe<input name="password" type="password" autocomplete="new-password" required minlength="12"></label>
            <label>Confirmer le mot de passe<input name="password_confirmation" type="password" autocomplete="new-password" required minlength="12"></label>
            <label><input name="confirm_reset" type="checkbox" value="1" required style="width:auto"> Je confirme la réinitialisation de ce compte administrateur.</label>
            <button type="submit">Réinitialiser le mot de passe</button>
        </form>
    </section>
    <p id="result" role="status" aria-live="polite"></p>
</main>
<script>
    const tokenField = document.getElementById('setup-token');
    const result = document.getElementById('result');
    document.querySelectorAll('form[data-action]').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!tokenField.value) {
                result.textContent = 'Saisissez le secret temporaire.';
                return;
            }
            const data = Object.fromEntries(new FormData(form).entries());
            data.action = form.dataset.action;
            result.textContent = 'Traitement…';
            try {
                const response = await fetch(@json(route('admin.setup.store')), {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'X-Admin-Setup-Token': tokenField.value,
                    },
                    body: JSON.stringify(data),
                    credentials: 'same-origin',
                });
                const payload = await response.json();
                result.textContent = payload.message || 'La demande a échoué.';
                if (response.ok) {
                    form.reset();
                    tokenField.value = '';
                    result.textContent += ' Retirez maintenant ADMIN_SETUP_TOKEN d’EthioDeploy et rechargez la configuration.';
                } else if (payload.errors) {
                    result.textContent += '\n' + Object.values(payload.errors).flat().join('\n');
                }
            } catch (_) {
                result.textContent = 'La demande a échoué. Vérifiez la connexion puis le statut de la configuration.';
            }
        });
    });
</script>
</body>
</html>
