# Överlåtelseavtal-mallar

Här ligger de två uppladdade PDF-mallarna som Överlåtelseavtal-fliken använder, en per försäkringsbolag:

| Bolag | Filnamn (default) |
| --- | --- |
| Trygg Hansa | `Overlatelseavtal_Trygg-Hansa_Bilglas_Stenskott_Rutbyte.pdf` |
| Länsförsäkringar | `ÖVERLÄTELSEAVTAL AV FÖRSÄKRINGSERSÄTTNING LF.pdf` |

- Fliken söker upp dessa namn i `$overlatelseTemplateNames` i `tabs/overlatelseavtal.php` (rad 109+); namnen kan justeras där om de ändras vid uppladdning.
- Mappen skyddas av den befintliga `pdf/.htaccess` (Require all denied) och servas via `?view_file=`/`?download_file=`-rutterna.
- **Bakgrundsrendering:** FPDF kan inte importera PDF-sidor som bild, så varje mall renderas till en PNG-bakgrund som ligger i `png/overlatelseavtal/<bolag-slug>.png` (committade i repot, 150 DPI). `overlatelseavtal_find_background()` i `includes/overlatelseavtal_pdf.php` läggermärker dessa PNG-filer först. Om en PNG-bakgrund saknas rapporteras `overlatelse.template_missing` så personalen kan rendera om mallen.
- **Kontorskarta:** `overlatelseavtal_field_map_for()` i `includes/overlatelseavtal_pdf.php` innehåller verifierade koordinater hämtade från båda mallarnas layout (TH: ReportLab content-stream; LF: Word AcroForm-fält), omvandlade från PDF-points (botten-upp) till mm (topp-ned): `top_mm = (841.92 − y_pt) × 0.3528`. Värden fylls i direkt på dessa positioner, tillsammans med kryssmarkering för LF:s Fabrikat-alternativ (Toyota/Lexus/Suzuki).
- **Företagsuppgifter:** Företagsnamn och organisationsnummer fylls från Inställningar → Företag (`company_name`/`company_orgnr`) i Verkstad-fälten på båda mallarna.
