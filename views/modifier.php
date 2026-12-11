
<?php

require_once '../config/auth.php';
require_once '../config/database.php';
require_once '../includes/student_helpers.php';

$titre = 'Modifier un étudiant';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    header('Location: liste.php');
    exit;
}

try {
    $stmt = $pdo->prepare(
            "SELECT s.*, p.departement_id
             FROM students s
             JOIN parcours p ON p.id = s.parcours_id
             JOIN departements d ON d.id = p.departement_id
             WHERE s.id = :id AND s.deleted_at IS NULL
               AND p.deleted_at IS NULL AND d.deleted_at IS NULL"
    );
    $stmt->execute(['id' => $id]);
    $etudiant = $stmt->fetch();

    $departements = $pdo->query(
            "SELECT id, nom FROM departements WHERE deleted_at IS NULL ORDER BY nom"
    )->fetchAll();

    $parcoursRows = $pdo->query(
            "SELECT id, departement_id, nom FROM parcours WHERE deleted_at IS NULL ORDER BY nom"
    )->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Impossible de charger le dossier étudiant.");
}

if (!$etudiant) {
    header('Location: liste.php?erreur=introuvable');
    exit;
}

$parcoursOptions = [];

foreach ($parcoursRows as $parcoursRow) {
    $parcoursOptions[$parcoursRow['departement_id']][$parcoursRow['id']] = $parcoursRow['nom'];
}

$erreur = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken($_POST['csrf_token'] ?? null);

    $nom = studentPostString('nom');
    $prenom = studentPostString('prenom');
    $email = studentPostString('email');
    $telephone = studentPostString('telephone');
    $date_naissance = studentPostString('date_naissance');
    $sexe = studentPostString('sexe');
    $departementId = studentPostString('departement_id');
    $parcoursId = studentPostString('parcours_id');
    $niveau = studentPostString('niveau');
    $ville = studentPostString('ville');
    $interets = studentPostString('interets');
    $newsletter = studentPostString('newsletter') === '1' ? 1 : 0;

    if ($nom === '' || $prenom === '' || $email === '' ||
            $departementId === '' || $parcoursId === '') {

        $erreur = "Veuillez remplir les champs obligatoires.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $erreur = "Adresse email invalide.";

    } elseif (
            strlen($nom) > 100 ||
            strlen($prenom) > 100 ||
            strlen($email) > 150 ||
            strlen($telephone) > 30 ||
            strlen($ville) > 100
    ) {

        $erreur = "Un ou plusieurs champs dépassent la longueur autorisée.";

    } elseif (!isValidBirthDate($date_naissance)) {

        $erreur = "La date de naissance doit être une date passée valide.";

    } elseif ($sexe !== '' && !in_array($sexe, ['Masculin', 'Féminin'], true)) {

        $erreur = "Veuillez choisir une valeur valide pour le sexe.";

    } elseif ($niveau !== '' && !in_array($niveau, ['L1', 'L2', 'L3', 'M1', 'M2'], true)) {

        $erreur = "Veuillez choisir un niveau valide.";

    } elseif (
            !ctype_digit((string)$departementId) ||
            !ctype_digit((string)$parcoursId) ||
            !isset($parcoursOptions[$departementId]) ||
            !array_key_exists($parcoursId, $parcoursOptions[$departementId])
    ) {

        $erreur = "Veuillez choisir un parcours correspondant au département.";

    } else {

        $photoPath = null;
        try {
            $check = $pdo->prepare(
                    "SELECT id FROM students
                 WHERE email = :email AND id != :id AND deleted_at IS NULL"
            );

            $check->execute([
                    'email' => $email,
                    'id' => $id
            ]);

            if ($check->fetch()) {
                $erreur = "Cette adresse email est déjà utilisée.";
            } else {
                $photoPath = saveStudentPhoto($_FILES['photo'] ?? null);

                $sql = "UPDATE students SET
                    nom = :nom,
                    prenom = :prenom,
                    email = :email,
                    telephone = :telephone,
                    date_naissance = :date_naissance,
                    sexe = :sexe,
                    parcours_id = :parcours_id,
                    niveau = :niveau,
                    ville = :ville,
                    interets = :interets,
                    photo = :photo,
                    newsletter = :newsletter
                    WHERE id = :id";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                        'nom' => $nom,
                        'prenom' => $prenom,
                        'email' => $email,
                        'telephone' => $telephone ?: null,
                        'date_naissance' => $date_naissance ?: null,
                        'sexe' => $sexe ?: null,
                        'parcours_id' => $parcoursId,
                        'niveau' => $niveau ?: null,
                        'ville' => $ville ?: null,
                        'interets' => $interets ?: null,
                        'photo' => $photoPath ?? $etudiant['photo'],
                        'newsletter' => $newsletter,
                        'id' => $id
                ]);

                if ($photoPath !== null) {
                    deleteStudentPhoto($etudiant['photo']);
                }

                header('Location: liste.php?modification=success');
                exit;
            }
        } catch (RuntimeException $e) {
            $erreur = $e->getMessage();
        } catch (PDOException $e) {
            deleteStudentPhoto($photoPath);
            error_log($e->getMessage());
            $erreur = $e->getCode() === '23000'
                    ? "Cette adresse email est déjà utilisée."
                    : "Une erreur est survenue pendant la modification. Vérifiez les données puis réessayez.";
        }
    }

    $etudiant = array_merge($etudiant, [
            'nom' => $nom,
            'prenom' => $prenom,
            'email' => $email,
            'telephone' => $telephone,
            'date_naissance' => $date_naissance,
            'sexe' => $sexe,
            'departement_id' => $departementId,
            'parcours_id' => $parcoursId,
            'niveau' => $niveau,
            'ville' => $ville,
            'interets' => $interets,
            'newsletter' => $newsletter
    ]);

}

require_once '../includes/header.php';

?>

<section class="page-heading">
    <div>
        <span class="eyebrow">MISE À JOUR DU DOSSIER</span>
        <h1>Modifier un étudiant</h1>
        <p>Modifiez les informations de cet étudiant.</p>
    </div>

    <a href="liste.php" class="btn btn-light">← Retour</a>
</section>

<section class="panel form-panel">

    <?php if ($erreur !== ''): ?>
        <div class="alert-error"><?= e($erreur) ?></div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

        <div class="form-grid">

            <div class="form-group">
                <label for="nom">Nom <span class="required-mark">*</span></label>
                <input type="text" name="nom" id="nom" maxlength="100"
                       value="<?= e($etudiant['nom']) ?>" required>
            </div>

            <div class="form-group">
                <label for="prenom">Prénom <span class="required-mark">*</span></label>
                <input type="text" name="prenom" id="prenom" maxlength="100"
                       value="<?= e($etudiant['prenom']) ?>" required>
            </div>

            <div class="form-group">
                <label for="email">Email <span class="required-mark">*</span></label>
                <input type="email" name="email" id="email" maxlength="150"
                       value="<?= e($etudiant['email']) ?>" required>
            </div>

            <div class="form-group">
                <label for="telephone">Téléphone <span class="optional-mark">(facultatif)</span></label>
                <input type="tel" name="telephone" id="telephone" maxlength="30"
                       value="<?= e($etudiant['telephone']) ?>">
            </div>

            <div class="form-group">
                <label for="date_naissance">Date de naissance <span class="optional-mark">(facultatif)</span></label>
                <input type="date" name="date_naissance" id="date_naissance" max="<?= date('Y-m-d') ?>"
                       value="<?= e($etudiant['date_naissance']) ?>">
            </div>

            <div class="form-group">
                <label for="sexe">Sexe <span class="optional-mark">(facultatif)</span></label>
                <select name="sexe" id="sexe">
                    <option value="">Choisir</option>
                    <option value="Masculin" <?= $etudiant['sexe'] === 'Masculin' ? 'selected' : '' ?>>Masculin</option>
                    <option value="Féminin" <?= $etudiant['sexe'] === 'Féminin' ? 'selected' : '' ?>>Féminin</option>
                </select>
            </div>

            <div class="form-group">
                <label for="departement">Département <span class="required-mark">*</span></label>
                <select name="departement_id" id="departement" required>
                    <option value="">Choisir un département</option>
                    <?php foreach ($departements as $departement): ?>
                        <option value="<?= (int)$departement['id'] ?>"
                                <?= (string)$etudiant['departement_id'] === (string)$departement['id'] ? 'selected' : '' ?>>
                            <?= e($departement['nom']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="parcours">Parcours <span class="required-mark">*</span></label>
                <select name="parcours_id" id="parcours" required>
                    <option value="">Choisir un parcours</option>
                </select>
            </div>

            <div class="form-group">
                <label for="niveau">Niveau <span class="optional-mark">(facultatif)</span></label>
                <select name="niveau" id="niveau">
                    <option value="">Choisir</option>
                    <?php foreach (['L1', 'L2', 'L3', 'M1', 'M2'] as $n): ?>
                        <option value="<?= e($n) ?>"
                                <?= $etudiant['niveau'] === $n ? 'selected' : '' ?>>
                            <?= e($n) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="ville">Ville <span class="optional-mark">(facultatif)</span></label>
                <input type="text" name="ville" id="ville" maxlength="100"
                       value="<?= e($etudiant['ville']) ?>">
            </div>

            <div class="form-group full-width">
                <label for="interets">Centres d'intérêt <span class="optional-mark">(facultatif)</span></label>
                <textarea name="interets" id="interets"><?= e($etudiant['interets']) ?></textarea>
            </div>

            <div class="form-group full-width photo-upload">
                <label for="photo">Photo de profil <span class="optional-mark">(facultatif, JPG/PNG/WebP, 2 Mo maximum)</span></label>
                <div class="photo-frame photo-frame--form">
                    <?php if (!empty($etudiant['photo'])): ?>
                        <img id="photo-preview" src="../<?= e($etudiant['photo']) ?>" alt="Photo de <?= e($etudiant['prenom']) ?>">
                        <span id="photo-placeholder" hidden><?= e(strtoupper(substr($etudiant['prenom'], 0, 1))) ?></span>
                    <?php else: ?>
                        <img id="photo-preview" alt="Aperçu de la photo choisie" hidden>
                        <span id="photo-placeholder"><?= e(strtoupper(substr($etudiant['prenom'], 0, 1))) ?></span>
                    <?php endif; ?>
                </div>
                <input type="file" name="photo" id="photo" accept="image/jpeg,image/png,image/webp">
                <small class="field-help">Laissez vide pour conserver la photo actuelle. Minimum 80 × 80 pixels.</small>
            </div>

            <div class="form-group full-width">
                <label class="checkbox-label">
                    <input type="checkbox" name="newsletter" value="1"
                            <?= $etudiant['newsletter'] ? 'checked' : '' ?>>
                    Recevoir la newsletter
                </label>
            </div>

        </div>

        <div class="form-buttons">
            <button type="submit" class="btn btn-primary">
                Enregistrer les modifications
            </button>

            <a href="liste.php" class="btn btn-light">Annuler</a>
        </div>

    </form>

</section>

<script>
    const parcoursData = <?= json_encode($parcoursOptions, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const departementSelect = document.getElementById('departement');
    const parcoursSelect = document.getElementById('parcours');
    const photoInput = document.getElementById('photo');
    const photoPreview = document.getElementById('photo-preview');
    const photoPlaceholder = document.getElementById('photo-placeholder');
    const ancienParcours = <?= json_encode((string)($etudiant['parcours_id'] ?? '')) ?>;
    let photoPreviewUrl = null;

    function actualiserParcours() {
        const departementId = departementSelect.value;
        parcoursSelect.innerHTML = '';

        const optionInitiale = document.createElement('option');
        optionInitiale.value = '';
        optionInitiale.textContent = 'Choisir un parcours';
        parcoursSelect.appendChild(optionInitiale);

        if (parcoursData[departementId]) {
            Object.entries(parcoursData[departementId]).forEach(([id, nom]) => {
                const option = document.createElement('option');
                option.value = id;
                option.textContent = nom;
                if (id === ancienParcours) {
                    option.selected = true;
                }
                parcoursSelect.appendChild(option);
            });
        }
    }

    departementSelect.addEventListener('change', actualiserParcours);

    photoInput.addEventListener('change', () => {
        const fichier = photoInput.files[0];
        if (!fichier) {
            return;
        }

        if (photoPreviewUrl !== null) {
            URL.revokeObjectURL(photoPreviewUrl);
        }

        photoPreviewUrl = URL.createObjectURL(fichier);
        photoPreview.src = photoPreviewUrl;
        photoPreview.hidden = false;
        photoPlaceholder.hidden = true;
    });

    actualiserParcours();
</script>

<?php require_once '../includes/footer.php'; ?>
