{{-- Styles des actes (contrat, attestation) : autonomes, pour l'aperçu, l'impression et DomPDF. --}}
@php $dc ??= \App\Support\Charte\Charte::documents(); @endphp
@once
<style>
    .acte-logo { display: block; max-height: 64px; max-width: 200px; margin: 0 0 10px; }
    .acte { position: relative; box-sizing: border-box; width: 100%; max-width: 820px; margin: 0 auto; padding: 48px 56px 44px; background: #fff; color: #16252b; font-family: Inter, 'Public Sans', 'DejaVu Sans', Arial, sans-serif; font-size: 12.5px; line-height: 1.6; }
    .acte * { box-sizing: border-box; }
    .acte table { width: 100%; border-collapse: collapse; }
    .acte td { vertical-align: top; }
    .acte p { margin: 0 0 8px; text-align: justify; }
    .acte-brand { margin: 0; font-size: 18px; font-weight: 700; color: #{{ $dc['primaire'] }}; }
    .acte-muted { color: #5b6b72; font-size: 11px; }
    .acte-ref { text-align: right; color: #5b6b72; font-size: 11px; }
    .acte h1 { margin: 30px 0 22px; font-size: 19px; font-weight: 700; text-align: center; color: #{{ $dc['secondaire'] }}; letter-spacing: .01em; }
    .acte .acte-subtitle { margin: -16px 0 22px; text-align: center; color: #5b6b72; }
    .acte h2 { margin: 18px 0 6px; font-size: 13px; font-weight: 700; color: #{{ $dc['secondaire'] }}; }
    .acte-parties td { width: 50%; padding: 10px 12px; border: 1px solid #e3e8ea; }
    .acte-parties p { margin: 0; text-align: left; }
    .acte-entre { margin: 18px 0 10px; font-weight: 600; }
    .acte-sign { margin-top: 28px; }
    .acte-sign td { width: 50%; padding: 10px 12px; height: 120px; border: 1px dashed #9aa8ae; }
    .acte-sign td + td { border-left: 0; }
    .acte-sign p { margin: 0; text-align: left; }
    .acte-cachet { width: 52%; margin: 30px 0 0 auto; }
    .acte-cachet td { height: 140px; padding: 10px 12px; border: 1px dashed #9aa8ae; }
    .acte-cachet p { margin: 0; text-align: left; }
    .acte-fait { margin-top: 22px; }
    .acte-signature { display: block; max-height: 70px; max-width: 220px; margin: 6px 0 4px; }
    .acte-certificat { page-break-before: always; }
    .acte-certificat table { width: 100%; border-collapse: collapse; margin: 6px 0 14px; }
    .acte-certificat th, .acte-certificat td { text-align: left; vertical-align: top; padding: 5px 8px; border: 1px solid #e3e8ea; font-size: 10px; }
    .acte-certificat th { width: 34%; background: #f4f7f6; font-weight: 600; }
    .acte-certificat .acte-hash { font-family: 'DejaVu Sans Mono', monospace; font-size: 8.5px; word-break: break-all; }
    .acte--attestation p { font-size: 14px; line-height: 1.8; margin-bottom: 14px; }
    .acte--attestation .acte-head p { font-size: 11px; line-height: 1.6; margin-bottom: 0; }
    .acte--attestation .acte-head p.acte-brand { font-size: 18px; }
</style>
@endonce
