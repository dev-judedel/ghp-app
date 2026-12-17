{{-- Receipt styles shared by the print page and the PDF. Tables and plain
     borders only (no flex/grid/shadows) so dompdf renders it the same way a
     browser does. DejaVu Sans is bundled with dompdf and, unlike Helvetica,
     has the peso sign. --}}
body { font-family: 'DejaVu Sans', Helvetica, Arial, sans-serif; font-size: 10.5px; color: #16211D; }
.receipt { width: 100%; }
.rc-header { text-align: center; border-top: 3px solid #0F5C50; border-bottom: 3px solid #0F5C50; padding: 14px 0 12px; margin-bottom: 16px; }
.rc-org { font-size: 17px; font-weight: bold; letter-spacing: 0.08em; color: #0A3F37; }
.rc-title { font-size: 12px; letter-spacing: 0.14em; color: #0F5C50; margin-top: 4px; }
.rc-ref { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
.rc-ref td { padding: 6px 8px; background: #EEF4F2; font-size: 12px; }
.rc-ref td.label { color: #5B6B65; width: 130px; }
.rc-ref td.value { font-weight: bold; color: #0A3F37; }
.receipt h2 { font-size: 10.5px; margin: 18px 0 6px; color: #0F5C50; text-transform: uppercase; letter-spacing: 0.05em; border-bottom: 1.5px solid #0F5C50; padding-bottom: 4px; }
table.kv { width: 100%; border-collapse: collapse; }
table.kv td { padding: 4px 6px; vertical-align: top; }
table.kv td.label { color: #5B6B65; width: 150px; }
table.amounts { width: 100%; border-collapse: collapse; }
table.amounts td { padding: 6px 0; border-bottom: 1px dashed #B9C6C0; font-size: 11.5px; }
table.amounts td.amt { text-align: right; font-weight: bold; }
table.amounts tr.total td { font-size: 14px; color: #0F5C50; border-bottom: none; border-top: 2px solid #0F5C50; padding-top: 9px; }
.rc-note { margin-top: 26px; padding-top: 10px; border-top: 1px solid #B9C6C0; font-size: 9.5px; color: #5B6B65; text-align: center; }
table.gen { width: 100%; border-collapse: collapse; margin-top: 10px; }
table.gen td { padding: 3px 6px; font-size: 10px; }
table.gen td.label { color: #5B6B65; width: 100px; }
