<?php
declare(strict_types=1);

function pv_consent_definitions(): array {
    return [
        'loyalty' => ['title'=>'Правила программы лояльности и использования сайта', 'label'=>'Мне исполнилось 18 лет, и я принимаю', 'required'=>true],
        'personal_data' => ['title'=>'Согласие на обработку персональных данных', 'label'=>'Даю согласие', 'required'=>true],
        'privacy' => ['title'=>'Политика обработки и защиты персональных данных', 'label'=>'', 'required'=>false, 'informational'=>true],
    ];
}

// null = explicitly disabled; invalid enabled configuration throws (fail closed).
function pv_consent_documents(array $config): ?array {
    if (($config['enabled'] ?? null) === false) return null;
    if (($config['enabled'] ?? null) !== true || !is_array($config['documents'] ?? null)) {
        throw new RuntimeException('Invalid registration documents configuration');
    }
    $result = [];
    foreach (pv_consent_definitions() as $key => $definition) {
        $doc = $config['documents'][$key] ?? null;
        if (!is_array($doc) || !is_string($doc['version'] ?? null) ||
            !preg_match('/\A[A-Za-z0-9._-]{1,64}\z/D', $doc['version']) ||
            !is_string($doc['text'] ?? null) || trim($doc['text']) === '' ||
            strlen($doc['text']) > 262144 || !preg_match('//u', $doc['text'])) {
            throw new RuntimeException('Missing or invalid registration document: '.$key);
        }
        $definition['version'] = $doc['version'];
        $definition['text'] = $doc['text'];
        // Bind exactly the text, label, title, requirement and declared version presented.
        $definition['hash'] = hash('sha256', json_encode($definition, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $result[$key] = $definition;
    }
    // The policy is published for information, not a third consent.
    // Bind its version to the presented personal-data form to reject stale pages.
    $result['personal_data']['policy_hash'] = $result['privacy']['hash'];
    unset($result['personal_data']['hash']);
    $result['personal_data']['hash'] = hash('sha256', json_encode($result['personal_data'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    return $result;
}

function pv_consent_current(): ?array {
    static $loaded = false, $docs = null;
    if (!$loaded) {
        $docs = pv_consent_documents(require __DIR__.'/registration_documents.php');
        $loaded = true;
    }
    return $docs;
}

function pv_consent_validate(array $docs, $submitted): array {
    $choices = array_filter($docs, static fn(array $doc): bool => empty($doc['informational']));
    if (!is_array($submitted) || count($submitted) !== count($choices)) {
        throw new InvalidArgumentException('Подтвердите обязательные документы регистрации.');
    }
    $accepted = [];
    foreach ($choices as $key => $doc) {
        $choice = $submitted[$key] ?? null;
        if (!is_array($choice) || !is_string($choice['hash'] ?? null) ||
            !hash_equals($doc['hash'], $choice['hash'])) {
            throw new InvalidArgumentException('Редакция документов изменилась. Обновите страницу и ознакомьтесь с документами.');
        }
        if (!is_bool($choice['accepted'] ?? null)) {
            throw new InvalidArgumentException('Укажите согласия самостоятельно.');
        }
        if ($doc['required'] && !$choice['accepted']) {
            throw new InvalidArgumentException('Подтвердите обязательные документы регистрации.');
        }
        $accepted[$key] = $choice['accepted'];
    }
    return $accepted;
}

function pv_consent_schema(mysqli $db): void {
    // Must run before begin_transaction: MySQL DDL causes implicit commits.
    $probe = $db->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='pv_registration_consents'");
    if (!$probe) throw new RuntimeException('Consent schema probe failed');
    $exists = $probe->num_rows > 0;
    $probe->free();
    if (!$exists && !$db->query("CREATE TABLE IF NOT EXISTS pv_registration_consents (
        user_id BIGINT UNSIGNED NOT NULL,
        document_key VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        document_version VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        document_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        document_title VARCHAR(255) NOT NULL,
        action_label VARCHAR(255) NOT NULL,
        document_text MEDIUMTEXT NOT NULL,
        accepted TINYINT(1) NOT NULL,
        required_choice TINYINT(1) NOT NULL,
        recorded_at DATETIME(6) NOT NULL COMMENT 'UTC',
        PRIMARY KEY (user_id, document_key),
        KEY consent_audit (document_key, accepted, recorded_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")) {
        throw new RuntimeException('Consent schema creation failed');
    }
    // A non-transactional users table cannot participate in atomic registration.
    $engines = $db->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('users','pv_registration_consents')");
    if (!$engines) throw new RuntimeException('Consent storage engine probe failed');
    $found = [];
    while ($row = $engines->fetch_assoc()) $found[$row['TABLE_NAME']] = $row['ENGINE'];
    $engines->free();
    foreach (['users','pv_registration_consents'] as $name) {
        if (strcasecmp((string)($found[$name] ?? ''), 'InnoDB') !== 0) {
            throw new RuntimeException('Transactional registration storage required');
        }
    }
}

// Caller owns the transaction: never commit, mutate history or run DDL here.
function pv_consent_record(mysqli $db, int $userId, array $docs, array $accepted): void {
    $stmt = $db->prepare("INSERT INTO pv_registration_consents
        (user_id, document_key, document_version, document_hash, document_title, action_label,
         document_text, accepted, required_choice, recorded_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(6))");
    if (!$stmt) throw new RuntimeException('Consent insert prepare failed');
    try {
        foreach ($docs as $key => $doc) {
            if (!empty($doc['informational'])) continue;
            $version = $doc['version']; $hash = $doc['hash']; $title = $doc['title'];
            $label = $doc['label']; $body = $doc['text']; $yes = (int)$accepted[$key];
            $required = (int)$doc['required'];
            if (!$stmt->bind_param('issssssii', $userId, $key, $version, $hash, $title, $label, $body, $yes, $required)
                || !$stmt->execute()) throw new RuntimeException('Consent insert failed');
        }
    } finally {
        $stmt->close();
    }
}

function pv_consent_escape(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function pv_consent_form(array $docs): void {
    ?>
    <fieldset class="pv-consents" id="pv-registration-consents">
        <legend>Документы и согласия</legend>
        <?php foreach ($docs as $key => $doc): if (!empty($doc['informational'])) continue; ?>
        <div class="pv-consent-row">
            <input type="checkbox" id="pv-consent-<?= pv_consent_escape($key) ?>"
                data-consent-key="<?= pv_consent_escape($key) ?>"
                data-consent-hash="<?= pv_consent_escape($doc['hash']) ?>"
                aria-labelledby="pv-choice-<?= pv_consent_escape($key) ?> pv-doc-<?= pv_consent_escape($key) ?>"
                autocomplete="off" <?= $doc['required'] ? 'required' : '' ?>>
            <div class="pv-consent-copy">
                <label id="pv-choice-<?= pv_consent_escape($key) ?>" for="pv-consent-<?= pv_consent_escape($key) ?>"><?= pv_consent_escape($doc['label']) ?></label>
                <button type="button" class="pv-doc-link" id="pv-doc-<?= pv_consent_escape($key) ?>" data-pv-document="<?= pv_consent_escape($key) ?>"><?= pv_consent_escape($doc['title']) ?></button>
            </div>
        </div>
        <?php endforeach; ?>
        <p><button type="button" class="pv-doc-link" data-pv-document="privacy"><?= pv_consent_escape($docs['privacy']['title']) ?></button></p>
    </fieldset>
    <?php
}

function pv_consent_dialog(array $docs): void {
    ?>
    <dialog id="pv-legal-dialog" class="pv-legal-dialog" aria-labelledby="pv-legal-title">
        <header><h2 id="pv-legal-title"></h2><button type="button" id="pv-legal-close" aria-label="Закрыть документ">×</button></header>
        <div class="pv-legal-version" id="pv-legal-version"></div>
        <article class="pv-legal-body" id="pv-legal-body" tabindex="0"></article>
    </dialog>
    <script type="application/json" id="pv-legal-documents"><?= json_encode($docs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
    <?php
}

