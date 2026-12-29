{{-- Spreadsheet style shared by PDF documents. The screen version is .sheet in resources/css/app.css. --}}
@page { margin: 28px 32px 40px; }
* { box-sizing: border-box; }
body { margin: 0; font-family: Helvetica, "DejaVu Sans", sans-serif; font-size: 9pt; line-height: 1.25; color: #1f2937; }
table { width: 100%; border-collapse: collapse; }

.doc-head td { padding: 0; vertical-align: bottom; }
.doc-logo { width: 104px; height: auto; display: block; margin-left: -7px; }
.doc-company { font-size: 8pt; color: #4b5563; padding-top: 2px; }
.doc-title { font-size: 14pt; font-weight: bold; color: #0F2A52; text-align: right; }
.doc-number { font-size: 9pt; color: #4b5563; text-align: right; padding-top: 2px; }
.doc-rule { border-top: 1.5pt solid #0F2A52; margin: 7px 0 9px; }

.details td, .sheet td, .sheet th { border: .6pt solid #b8c0cc; padding: 3px 5px; vertical-align: top; text-align: left; font-weight: normal; }
.details { table-layout: fixed; }
.details .label { background: #eef2f7; color: #4b5563; }
.details .strong, .sheet .strong { font-weight: bold; }

.sheet { margin-top: 10px; }
.sheet thead { display: table-header-group; }
.sheet tr { page-break-inside: avoid; }
.sheet thead th { background: #0F2A52; border-color: #0F2A52; color: #ffffff; font-size: 8.5pt; font-weight: bold; }
.sheet .even td { background: #f6f8fb; }
.sheet .num { text-align: right; white-space: nowrap; }
.sheet .mid { text-align: center; white-space: nowrap; }

.signatures { margin-top: 38px; page-break-inside: avoid; }
.signatures td { border-top: .6pt solid #6b7280; padding-top: 4px; font-size: 8.5pt; }
.signatures .gap { border-top: 0; width: 20%; }

.footer { position: fixed; bottom: -24px; left: 0; right: 0; font-size: 7.5pt; color: #6b7280; }
.footer .page { float: right; }
.footer .page:after { content: "Page " counter(page); }
