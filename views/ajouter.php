
<?php

require_once '../config/auth.php';
require_once '../config/database.php';
require_once '../includes/student_helpers.php';

$titre = 'Ajouter un étudiant';
$erreur = '';

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

try {
    $departements = $pdo->query(
            "SELECT id, nom, matricule_prefix FROM departements WHERE deleted_at IS NULL ORDER BY nom"
    )->fetchAll();

    $parcoursRows = $pdo->query(
            "SELECT id, departement_id, nom FROM parcours WHERE deleted_at IS NULL ORDER BY nom"
    )->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Impossible de charger les départements et parcours.");
}

$matriculePreviews = [];
foreach ($departements as $departement) {
    try {
        $matriculePreviews[$departement['id']] = [
            'numero' => nextStudentMatricule($pdo, (int)$departement['id']),
            'erreur' => ''
        ];
    } catch (RuntimeException $exception) {
        $matriculePreviews[$departement['id']] = [
            'numero' => '',
            'erreur' => $exception->getMessage()
        ];
    }
}

$parcoursOptions = [];
foreach ($parcoursRows as $parcoursRow) {
    $parcoursOptions[$parcoursRow['departement_id']][$parcoursRow['id']] = $parcoursRow['nom'];
}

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

    if (
            $nom === '' ||
            $prenom === '' ||
            $email === '' ||
            $departementId === '' ||
            $parcoursId === ''
    ) {

        $erreur = "Veuillez remplir tous les champs obligatoires.";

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

            // Vérifier les doublons
            $verification = $pdo->prepare(
                    "SELECT id FROM students WHERE email = :email AND deleted_at IS NULL"
            );

            $verification->execute([
                    'email' => $email
            ]);

            if ($verification->fetch()) {

                $erreur = "Cette adresse email existe déjà.";

            } else {

                $photoPath = saveStudentPhoto($_FILES['photo'] ?? null);
                $pdo->beginTransaction();
                $matricule = generateStudentMatricule($pdo, (int)$departementId);

                $sql = "INSERT INTO students (
                    numero_matricule,
                    nom,
                    prenom,
                    email,
                    telephone,
                    date_naissance,
                    sexe,
                    parcours_id,
                    niveau,
                    ville,
                    interets,
                    photo,
                    newsletter
                ) VALUES (
                    :matricule,
                    :nom,
                    :prenom,
                    :email,
                    :telephone,
                    :date_naissance,
                    :sexe,
                    :parcours_id,
                    :niveau,
                    :ville,
                    :interets,
                    :photo,
                    :newsletter
                )";

                $stmt = $pdo->prepare($sql);

                $stmt->execute([
                        'matricule' => $matricule,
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
                        'photo' => $photoPath,
                        'newsletter' => $newsletter
                ]);

                $studentId = (int)$pdo->lastInsertId();
                $inscription = $pdo->prepare(
                    'INSERT INTO inscriptions (student_id, parcours_id, annee_academique, niveau, type_inscription)
                     VALUES (:student_id, :parcours_id, :annee_academique, :niveau, :type_inscription)'
                );
                $inscription->execute([
                    'student_id' => $studentId,
                    'parcours_id' => $parcoursId,
                    'annee_academique' => currentAcademicYear(),
                    'niveau' => $niveau ?: null,
                    'type_inscription' => 'inscription'
                ]);
                $pdo->commit();

                header('Location: liste.php?ajout=success');
                exit;
            }

        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            deleteStudentPhoto($photoPath);

            $erreur = $ex->getMessage();

        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($ex->getMessage());

            deleteStudentPhoto($photoPath);
            $erreur = $ex->getCode() === '23000'
                    ? "Cette adresse email existe déjà ou le matricule n’a pas pu être attribué."
                    : "Une erreur est survenue pendant l’enregistrement. Vérifiez les données puis réessayez.";
        }
    }
}

require_once '../includes/header.php';

?>

<section class="page-heading">
    <div>
        <span class="eyebrow">NOUVEAU DOSSIER</span>
        <h1>Ajouter un étudiant</h1>
        <p>Remplissez les informations du nouvel étudiant.</p>
    </div>

    <a href="liste.php" class="btn btn-light">← Retour</a>
</section>

<section class="panel form-panel">

    <?php if ($erreur !== ''): ?>
        <div class="alert-error"><?= e($erreur) ?></div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

        <h3 class="form-section-title">Informations personnelles</h3>

        <div class="form-grid">

            <div class="form-group">
                <label for="nom">Nom <span class="required-mark">*</span></label>
                <input type="text" name="nom"
                       id="nom" maxlength="100"
                       value="<?= e(studentPostString('nom')) ?>" required>
            </div>

            <div class="form-group">
                <label for="prenom">Prénom <span class="required-mark">*</span></label>
                <input type="text" name="prenom"
                       id="prenom" maxlength="100"
                       value="<?= e(studentPostString('prenom')) ?>" required>
            </div>

            <div class="form-group">
                <label for="email">Email <span class="required-mark">*</span></label>
                <input type="email" name="email"
                       id="email" maxlength="150"
                       value="<?= e(studentPostString('email')) ?>" required>
            </div>

            <div class="form-group">
                <label for="telephone">Téléphone <span class="optional-mark">(facultatif)</span></label>
                <input type="tel" name="telephone" id="telephone" maxlength="30"
                       value="<?= e(studentPostString('telephone')) ?>">
            </div>

            <div class="form-group">
                <label for="date_naissance">Date de naissance <span class="optional-mark">(facultatif)</span></label>
                <input type="date" name="date_naissance" id="date_naissance"
                       max="<?= date('Y-m-d') ?>"
                       value="<?= e(studentPostString('date_naissance')) ?>">
            </div>

            <div class="form-group">
                <label for="sexe">Sexe <span class="optional-mark">(facultatif)</span></label>
                <select name="sexe" id="sexe">
                    <option value="">Choisir</option>
                    <option value="Masculin"
                            <?= studentPostString('sexe') === 'Masculin' ? 'selected' : '' ?>>
                        Masculin
                    </option>
                    <option value="Féminin"
                            <?= studentPostString('sexe') === 'Féminin' ? 'selected' : '' ?>>
                        Féminin
                    </option>
                </select>
            </div>

            <div class="form-group">
                <label for="ville">Ville <span class="optional-mark">(facultatif)</span></label>
                <input type="text" name="ville" id="ville" maxlength="100"
                       value="<?= e(studentPostString('ville')) ?>">
            </div>

        </div>

        <h3 class="form-section-title">Informations académiques</h3>

        <div class="form-grid">

            <div class="form-group">
                <label for="numero_matricule">Matricule (automatique)</label>
                <input type="text" id="numero_matricule" value="" readonly
                       placeholder="Choisissez un département" aria-describedby="matricule-help">
                <small class="field-help" id="matricule-help" aria-live="polite">
                    Le matricule sera attribué automatiquement selon le département choisi.
                </small>
            </div>

            <div class="form-group">
                <label for="departement">Département <span class="required-mark">*</span></label>

                <select name="departement_id" id="departement" required>
                    <option value="">Choisir un département</option>

                    <?php foreach ($departements as $departement): ?>
                        <option value="<?= (int)$departement['id'] ?>"
                                <?= studentPostString('departement_id') === (string)$departement['id'] ? 'selected' : '' ?>>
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
                    <option value="">Choisir un niveau</option>

                    <?php foreach (['L1', 'L2', 'L3', 'M1', 'M2'] as $n): ?>
                        <option value="<?= $n ?>"
                                <?= studentPostString('niveau') === $n ? 'selected' : '' ?>>
                            <?= $n ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="form-group full-width">
                <label for="interets">Centres d'intérêt <span class="optional-mark">(facultatif)</span></label>

                <textarea name="interets" id="interets"
                          placeholder="Ex : Informatique, sport, musique..."><?= e(studentPostString('interets')) ?></textarea>
            </div>

            <div class="form-group full-width">
                <label for="photo">Photo de profil <span class="optional-mark">(facultatif, JPG/PNG/WebP, 2 Mo maximum)</span></label>
                <div class="photo-frame photo-frame--form">
                    <img id="photo-preview" alt="Aperçu de la photo choisie" hidden>
                    <span id="photo-placeholder">Photo</span>
                </div>
                <input type="file" name="photo" id="photo" accept="image/jpeg,image/png,image/webp">
                <small class="field-help">La photo doit mesurer au minimum 80 × 80 pixels.</small>
            </div>

            <div class="form-group full-width">
                <label class="checkbox-label">
                    <input type="checkbox" name="newsletter" value="1"
                            <?= studentPostString('newsletter') === '1' ? 'checked' : '' ?>>
                    Recevoir la newsletter
                </label>
            </div>

        </div>

        <div class="form-buttons">

            <button type="submit" class="btn btn-primary">
                Enregistrer l'étudiant
            </button>

            <a href="liste.php" class="btn btn-light">Annuler</a>

        </div>

    </form>

</section>

<script>
    const parcoursData = <?= json_encode($parcoursOptions, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const matriculePreviews = <?= json_encode($matriculePreviews, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    const departementSelect = document.getElementById('departement');
    const parcoursSelect = document.getElementById('parcours');
    const matriculeInput = document.getElementById('numero_matricule');
    const matriculeHelp = document.getElementById('matricule-help');
    const photoInput = document.getElementById('photo');
    const photoPreview = document.getElementById('photo-preview');
    const photoPlaceholder = document.getElementById('photo-placeholder');

    const ancienParcours = <?= json_encode(studentPostString('parcours_id')) ?>;
    let photoPreviewUrl = null;

    function actualiserParcours() {

        const departementId = departementSelect.value;

        parcoursSelect.innerHTML = '';

        const optionInitiale = document.createElement('option');
        optionInitiale.value = '';
        optionInitiale.textContent = 'Choisir un parcours';

        parcoursSelect.appendChild(optionInitiale);

        if (parcoursData[departementId]) {

            Object.entries(parcoursData[departementId]).forEach(([valeur, texte]) => {

                const option = document.createElement('option');

                option.value = valeur;
                option.textContent = texte;

                if (valeur === ancienParcours) {
                    option.selected = true;
                }

                parcoursSelect.appendChild(option);
            });
        }
    }

    function actualiserMatricule() {
        const preview = matriculePreviews[departementSelect.value];
        matriculeInput.value = preview ? preview.numero : '';
        matriculeHelp.textContent = preview && preview.erreur
            ? preview.erreur
            : 'Aperçu du prochain numéro disponible. Le numéro définitif est confirmé lors de l’enregistrement.';
    }

    departementSelect.addEventListener('change', () => {
        actualiserParcours();
        actualiserMatricule();
    });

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
    actualiserMatricule();
</script>

<?php require_once '../includes/footer.php'; ?>
