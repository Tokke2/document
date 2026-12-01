<?php
// Rendered inside an existing, authorized form. Never submits or saves.
$voiceIsCustomer = $voiceFormKind === 'customer';
$voiceEn = ($portalLanguage ?? 'sv') === 'en';
$voicePrefix = $voiceIsCustomer ? 'customer-dictation' : 'article-dictation';
?>
<details class="form-dictation" data-form-dictation>
    <summary><?= $voiceEn ? 'Dictate a field' : 'Diktera ett fält' ?></summary>
    <p><?= $voiceEn ? 'Choose a field, dictate or type, then review and apply. Nothing is saved automatically. Speech may be processed by your browser provider; avoid sensitive details and consider who can hear you.' : 'Välj ett fält, diktera eller skriv, och granska innan du för in texten. Inget sparas automatiskt. Tal kan behandlas av webbläsarens leverantör; undvik känsliga uppgifter och tänk på vem som kan höra.' ?></p>
    <label for="<?= $voicePrefix ?>-target"><?= $voiceEn ? 'Field' : 'Fält' ?></label>
    <select id="<?= $voicePrefix ?>-target" data-dictation-target>
        <?php if ($voiceIsCustomer): ?>
            <option value="tc-name"><?= $voiceEn ? 'Name' : 'Namn' ?></option>
            <option value="tc-phone" data-kind="phone"><?= $voiceEn ? 'Phone' : 'Telefon' ?></option>
            <option value="tc-email"><?= $voiceEn ? 'Email' : 'E-post' ?></option>
            <option value="tc-reference-0"><?= $voiceEn ? 'Reference' : 'Referens' ?></option>
        <?php else: ?>
            <option value="invoice-article-name"><?= $voiceEn ? 'Description' : 'Beskrivning' ?></option>
            <option value="invoice-article-unit" data-kind="unit"><?= $voiceEn ? 'Unit' : 'Enhet' ?></option>
            <option value="invoice-article-price" data-kind="price"><?= $voiceEn ? 'Price per unit' : 'Pris per enhet' ?></option>
        <?php endif; ?>
    </select>
    <p><?= $voiceEn ? 'Speak one field at a time. Say phone numbers digit by digit; verify every digit. Prices are per unit.' : 'Tala in ett fält i taget. Säg telefonnummer siffra för siffra och kontrollera varje siffra. Priset är per enhet.' ?></p>
    <div class="form-dictation-actions">
        <button type="button" data-dictation-start><?= $voiceEn ? 'Start microphone' : 'Starta mikrofon' ?></button>
        <button type="button" data-dictation-stop hidden><?= $voiceEn ? 'Stop' : 'Stoppa' ?></button>
        <button type="button" data-dictation-cancel hidden><?= $voiceEn ? 'Cancel recording' : 'Avbryt inspelning' ?></button>
    </div>
    <label for="<?= $voicePrefix ?>-text"><?= $voiceEn ? 'Recognized text (editable)' : 'Igenkänd text (kan ändras)' ?></label>
    <textarea id="<?= $voicePrefix ?>-text" data-dictation-text rows="2" maxlength="1000"></textarea>
    <button type="button" data-dictation-apply><?= $voiceEn ? 'Apply to selected field' : 'För in i valt fält' ?></button>
    <p role="status" aria-live="polite" data-dictation-status><?= $voiceEn ? 'Review the field before saving.' : 'Kontrollera fältet innan du sparar.' ?></p>
</details>
