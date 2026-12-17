import type { CapituloManual } from '../types'

export const capituloFacturacion: CapituloManual = {
  id: 'facturacion',
  numero: '6',
  titulo: 'Invoicing and Accounting',
  descripcion:
    'Automatic and manual invoice generation, pending delivery notes, invoice and receipt printing, billing journal, credit note reversal, accounting transfer, Factura-e, and SII.',
  guias: [
    {
      id: 'facturacion-generacion',
      titulo: 'Automatic invoice generation',
      resumen:
        'How to batch-invoice pending credit delivery notes, review the preview before issuing, and email the PDF to configured customers.',
      rutas: ['/facturacion', '/facturacion/generacion'],
      etiquetas: [
        'invoicing',
        'invoice generation',
        'invoice delivery notes',
        'pending delivery notes',
        'batch',
        'proforma invoices',
        'series',
        'numbering',
        'email',
      ],
      pasos: [
        {
          titulo: 'Configure the invoicing options',
          detalle:
            'In the left panel, under Invoicing, choose the Company, Invoice Date, Grouping (Separate invoices/credit notes or Group invoices and credit notes), Invoice Type (Invoices or Proforma Invoices), Customer Type (Standard, Manual invoicing, or All), Selection (All, With Proforma, or Without Proforma), and, if needed, a Minimum Amount, Invoice Text, or Label Language.',
        },
        {
          titulo: 'Narrow down the delivery note ranges',
          detalle:
            'In Ranges, set the From / To values for Store, Terminal, Date, Salesperson, Customer, Delivery Note, and Payment Method. You can use the magnifying glass next to Salesperson, Customer, and Payment Method to search codes; if you only choose the From value, it is copied to To so you do not over-invoice.',
        },
        {
          titulo: 'Check the preview with Query',
          detalle:
            'Click Query to calculate the pending delivery notes and projected invoices without issuing any document yet. Review the Delivery Notes, Invoices, and Amount summary and filter the table columns if you want to verify a specific customer.',
        },
        {
          titulo: 'Issue the invoices with Run',
          detalle:
            'When the preview looks right, click Run in the top bar and confirm the prompt. The system numbers and generates the invoices (or proforma invoices) for the selected company and emails the PDF to customers who have email enabled.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Monthly invoicing for credit customers',
          escenario:
            'At month-end you need to invoice all standard credit delivery notes for your store dated up to the end of the month.',
          resultado:
            'Select your Company, set Invoice Date and Date To to the end of the month, leave Customer Type as Standard, click Query to review the projected total, and finally click Run.',
        },
      ],
      consejos: [
        'If you check Delivery notes from all companies, delivery notes issued by other stores will be included, but the invoices will be issued and numbered under the chosen Company.',
        'The Minimum Amount option skips groups whose sum does not reach that threshold and tells you how many groups fell below the minimum.',
        'Going to /facturacion redirects straight to this Invoice Generation screen.',
      ],
    },
    {
      id: 'facturacion-manual',
      titulo: 'Manual invoice generation and recurring delivery notes',
      resumen:
        'How to manually pick which pending delivery notes to invoice, override the invoice number or payment method, and generate recurring delivery notes.',
      rutas: ['/facturacion/manual'],
      etiquetas: [
        'manual invoicing',
        'manual generator',
        'select delivery notes',
        'recurring delivery notes',
        'gen.alb',
        'proforma',
        'invoice number',
      ],
      pasos: [
        {
          titulo: 'Set the invoicing options and search filters',
          detalle:
            'Under Invoicing, select Company, Invoice Date, Grouping, Type (Invoices or Proforma Invoices), Customer Type, and Selection. Optionally, you can enter a specific number in Invoice (or leave Auto) and choose a Payment Method different from the customer\'s default.',
        },
        {
          titulo: 'Search for pending delivery notes',
          detalle:
            'In Search Filters, narrow by Date, Delivery Note, or Customer (with the magnifying glass) and click Search. In the table you can sort by column header and type into the column filters to locate specific delivery notes.',
        },
        {
          titulo: 'Select the delivery notes and run invoicing',
          detalle:
            'Check the rows you want to invoice (or check the header checkbox to select all visible rows), verify the Delivery Notes and Amount counter, and click Run.',
        },
        {
          titulo: 'Print or email the generated invoices',
          detalle:
            'When issuing invoices (not proforma invoices), the print or email view opens so you can print them or send them by email, specifying the recipient if needed.',
        },
        {
          titulo: 'Generate recurring delivery notes with Gen.Alb',
          detalle:
            'If you work with recurring fees or delivery notes, click Gen.Alb in the top bar, specify the date range, and generate the pending delivery notes before invoicing them.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Invoicing two specific delivery notes for a customer',
          escenario:
            'A customer asks for an invoice covering only two deliveries from this week and wants a note printed on the invoice.',
          resultado:
            'Search for that Customer, enter the note in Invoice Text, check only those two delivery notes in the table, and click Run.',
        },
      ],
      consejos: [
        'If no delivery notes appear in the list, check the Customer Type filter (All by default) and make sure the sale has been finalized as a delivery note.',
        'Column filters narrow which rows remain visible and therefore which ones are checked when you select all.',
      ],
    },
    {
      id: 'facturacion-albaranes-pendientes',
      titulo: 'Pending delivery notes inquiry',
      resumen:
        'How to review uninvoiced delivery notes, view their full details, print an individual delivery note, or preview the list.',
      rutas: ['/facturacion/albaranes-pendientes'],
      etiquetas: [
        'pending delivery notes',
        'uninvoiced',
        'to be invoiced',
        'delivery notes list',
        'proforma',
      ],
      pasos: [
        {
          titulo: 'Apply ranges and options',
          detalle:
            'In Ranges, select Store (From / To), Date, Customer (with magnifying glass), and Delivery Note. In Options, choose whether to view All, With Proforma, or Without Proforma.',
        },
        {
          titulo: 'Review the list',
          detalle:
            'Click Search to load the pending delivery notes. You can sort by any column and use the search boxes under each header to filter instantly; click Clear filters to reset them.',
        },
        {
          titulo: 'Open a delivery note\'s details',
          detalle:
            'Click any row to open the delivery note details with its header data and lines. From that window you can click View / Print to preview or print it in A4 or receipt format according to the terminal\'s configuration.',
        },
        {
          titulo: 'Preview the full list',
          detalle:
            'Click Preview list in the top bar to generate a printable document with the pending delivery notes matching the current filter.',
        },
      ],
      consejos: [
        'This screen is for inquiry and control only: to issue invoices for these delivery notes, use Invoice Generation or Manual Invoice Generator.',
      ],
    },
    {
      id: 'facturacion-impresion',
      titulo: 'Invoice printing, email delivery, and Factura-e (FACe)',
      resumen:
        'How to search issued invoices, print them in A4, send them by email, mark them as printed, and download the Factura-e XML.',
      rutas: ['/facturacion/impresion'],
      etiquetas: [
        'invoice printing',
        'reprint invoice',
        'pdf',
        'email',
        'mail',
        'facturae',
        'factura-e',
        'face',
        'xml',
        'credit notes',
        'reverse charge',
      ],
      pasos: [
        {
          titulo: 'Filter the invoices you need',
          detalle:
            'In Options, choose Status (Pending Print, Printed, or All), Payment Type (All, Deferred credit / Status G, or Cash Status F), Invoice Type (All, Invoices F, or Credit Notes A), Billing (Standard or Reverse charge), Channel (Printer or Pending email), and Customers. Fill in the Store, Date, Customer, and Invoice Ranges and click Search.',
        },
        {
          titulo: 'Customize labels if needed',
          detalle:
            'Before printing, you can fill in Invoice Text and choose the Label Language (By country, Spanish, French, or English).',
        },
        {
          titulo: 'Select and print or email',
          detalle:
            'Check the invoices in the table and click Print. The A4 preview opens (using the template configured on the terminal) and asks whether you want to send them by email. Once printing is confirmed, the Printed column changes to Yes.',
        },
        {
          titulo: 'Mark as printed without generating a PDF',
          detalle:
            'If you already delivered the invoices another way and only want to update their status, select them and click Mark printed.',
        },
        {
          titulo: 'Download the Factura-e (FACe) XML',
          detalle:
            'Invoices enabled for Factura-e show an XML button in the FACe column. Click it to download the unsigned XML file so you can sign it externally before uploading it to FACe.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Reprinting an already printed cash invoice',
          escenario:
            'A customer asks for a copy of a cash invoice from last week.',
          resultado:
            'Set Status to All (or Printed), Payment Type to Cash (Status F), search by Customer or Invoice No., check the row, and click Print.',
        },
      ],
      consejos: [
        'If you choose Customers = Selected customers, you must enter Customer From or To before clicking Search.',
        'The Channel = Pending email option helps you find invoices that still need to be sent by email.',
        'Previewing does not change the Printed column status; an invoice is only marked as printed when you print it or click Mark printed.',
      ],
    },
    {
      id: 'facturacion-recibos',
      titulo: 'Receipt printing',
      resumen:
        'How to look up and print the payment receipts generated from credit invoices.',
      rutas: ['/facturacion/recibos'],
      etiquetas: [
        'receipts',
        'receipt printing',
        'due dates',
        'bills',
        'credit',
        'remitted',
        'settled',
      ],
      pasos: [
        {
          titulo: 'Filter the receipts to review',
          detalle:
            'Select the Store, Status (Pending, Settled, or All), Due Date From / Due Date To range, and optionally a Customer (with magnifying glass) or Invoice No. Click Search.',
        },
        {
          titulo: 'Review and narrow the list',
          detalle:
            'Check the Due Date, Invoice, Receipt, Customer, Company Name, Payment Method, Amount, and Status (Pending, Remitted, or Settled) in the table. You can filter by any column.',
        },
        {
          titulo: 'Select and print the receipts',
          detalle:
            'Check the receipts you want to issue and click Print in the header. The A4 preview window opens with the terminal\'s receipt template so you can confirm printing.',
        },
      ],
      consejos: [
        'Allow pop-up windows in your browser if the A4 preview does not open when you click Print.',
        'The terminal must have a receipt template configured in order to generate the A4 view.',
      ],
    },
    {
      id: 'facturacion-diario',
      titulo: 'Invoicing journal',
      resumen:
        'How to review the audit listing of issued invoices with a breakdown of taxable bases, VAT, surcharge, and IRPF, preview it, or export it to Excel.',
      rutas: ['/facturacion/diario'],
      etiquetas: [
        'invoicing journal',
        'invoice list',
        'audit',
        'vat',
        'taxable base',
        'irpf',
        'surcharge',
        'export excel',
        'csv',
      ],
      pasos: [
        {
          titulo: 'Set the ranges and options',
          detalle:
            'In Ranges, select Store (From / To), Date, Customer, and Invoice. In Options, filter by Type (All, Invoices F, or Credit Notes A) and Status (All, G — Deferred credit, or F — Cash).',
        },
        {
          titulo: 'Query the journal',
          detalle:
            'Click Search to load the tabular report showing each invoice and its tax breakdown (Base, VAT %, VAT, Surcharge %, Surcharge, IRPF %, IRPF, Amount, Payment, and P.M.) plus the GRAND TOTAL row.',
        },
        {
          titulo: 'Preview or export to Excel',
          detalle:
            'Click Preview to open the print-ready tabular journal, or Export Excel to download the CSV file with the complete breakdown.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Quarterly output VAT reconciliation',
          escenario:
            'You need to review all invoices and credit notes issued during the quarter and move them into a spreadsheet.',
          resultado:
            'Select the quarter\'s date range, leave Type as All and Status as All, click Search to verify the GRAND TOTAL, and download the file with Export Excel.',
        },
      ],
      consejos: [
        'Preview in the Journal generates the tabular audit listing, not individual invoice reprints (use Invoice Printing for that).',
      ],
    },
    {
      id: 'facturacion-retroceso',
      titulo: 'Reversal / rectifying invoice (credit note)',
      resumen:
        'How to cancel an issued invoice by generating a rectifying credit note (type A) without deleting the original invoice or causing numbering gaps.',
      rutas: ['/facturacion/retroceso'],
      etiquetas: [
        'reversal',
        'rectifying invoice',
        'credit note',
        'cancel invoice',
        'undo invoice',
        'numbering',
      ],
      pasos: [
        {
          titulo: 'Identify the invoice to rectify',
          detalle:
            'Select Type (Invoice F), choose the Store, and enter either the F invoice number or an already invoiced delivery note number in Invoice or Delivery Note No. Click Query.',
        },
        {
          titulo: 'Review the preview and warnings',
          detalle:
            'Verify the customer details, amount, linked delivery notes, and the negative amount of the credit note A to be created. Check whether any accounting or blocking warning prevents rectifying it.',
        },
        {
          titulo: 'Confirm the rectifying invoice',
          detalle:
            'If the invoice can be reversed, click Confirm rectifying invoice and accept the confirmation prompt. The system creates the credit note (A), preserves the original invoice, and keeps the delivery notes linked to it.',
        },
        {
          titulo: 'Review the outcome',
          detalle:
            'Once the credit note is created, you can click Rectify another, View journal to check the entry in the journal, or Go to printing to print or email the credit note.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Canceling an issued invoice with the wrong amount',
          escenario:
            'Invoice F-26000440 was issued with an error and you need to cancel it properly without breaking sequential numbering.',
          resultado:
            'Enter 26000440 in Invoice or Delivery Note No., click Query, verify the projected credit note, and click Confirm rectifying invoice; the corresponding credit note A is created while original invoice F is kept.',
        },
      ],
      consejos: [
        'The original invoice is never deleted and its delivery notes are not released, preventing numbering gaps.',
        'If you only remember the delivery note number, you can enter it anyway: the screen will resolve which invoice it belongs to.',
      ],
    },
    {
      id: 'facturacion-contabilidad',
      titulo: 'Accounting transfer of invoices and receipts',
      resumen:
        'How to transfer issued invoices to accounting (issued ledger, journal entries, and receivables) and recover unposted tickets from closed cash registers.',
      rutas: ['/facturacion/contabilidad'],
      etiquetas: [
        'accounting transfer',
        'accounting',
        'journal entries',
        'receivables',
        'issued ledger',
        'pending tickets',
        'closed registers',
        'open registers',
      ],
      pasos: [
        {
          titulo: 'Select the company and date range',
          detalle:
            'In the left panel, choose the Company (you can use the magnifying glass), Type (All, Invoices, or Credit Notes), and the From / To range. Click Search to list the invoices pending transfer.',
        },
        {
          titulo: 'Check unposted tickets from closed registers',
          detalle:
            'In the top block Unposted tickets from closed registers, click Simulate to check whether there are closed sessions pending posting for that store and period. Review any warnings about tickets in open registers or per-session errors.',
        },
        {
          titulo: 'Transfer pending tickets if applicable',
          detalle:
            'If the simulation detects pending closed sessions and the store has its own accounting enabled, click Transfer tickets to post them.',
        },
        {
          titulo: 'Select and transfer the invoices',
          detalle:
            'In the lower table, check the invoices to post (you can use the column filters to narrow them down), check the counter and Selected Amount, and click Transfer. Confirm the prompt to generate the issued ledger, accounting entries, and receivables.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Posting the week\'s invoices to accounting',
          escenario:
            'You want to post all invoices and credit notes issued this week at your store to accounting.',
          resultado:
            'Enter your Company and the week\'s From / To dates, click Search, check all invoices in the table, and click Transfer; the system reports the total number of invoices, entries, and receivables created.',
        },
      ],
      consejos: [
        'If the simulator warns about tickets in open registers, you must close those registers first from Cash Reconciliation before transferring them.',
        'If a store does not have its own accounting enabled, the Transfer tickets button stays disabled and the corresponding notice is shown.',
        'When closing a register in Cash Reconciliation, tickets are transferred automatically if the store has accounting enabled; the top block is used to recover sessions that were left pending.',
      ],
    },
    {
      id: 'facturacion-sii',
      titulo: 'SII: XML generation and validation for issued invoices',
      resumen:
        'How to review issued invoices for a company and period, fix validation errors, generate the SII XML, and download the monthly batch or an individual record.',
      rutas: ['/facturacion/sii'],
      etiquetas: [
        'sii',
        'aeat',
        'tax agency',
        'xml',
        'issued invoices',
        'validation',
        'sii batch',
      ],
      pasos: [
        {
          titulo: 'Choose company, fiscal year, and period',
          detalle:
            'In Company and period, select a single Company, the Fiscal Year, and the Month (or Full year for inquiry). Check Regenerate already generated ones only if you need to rebuild previously created XML files. Click Search.',
        },
        {
          titulo: 'Check the holder and validations',
          detalle:
            'Review the Holder box (name, tax ID, and any errors) and the Invoices pending generation table. The Check column shows Valid for valid invoices or details the errors preventing XML generation.',
        },
        {
          titulo: 'Generate and validate the XML',
          detalle:
            'Check the valid invoices you want to prepare (or leave none checked to include all valid ones) and click Generate XML (or Generate XML for all valid). Confirm the prompt to generate and validate the XML against the official AEAT schema.',
        },
        {
          titulo: 'Download the monthly or per-invoice XML',
          detalle:
            'To download the complete batch, make sure a specific Month is selected and click Download month XML. Under Prepared invoices register you can also download each invoice\'s individual file with its XML button.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Preparing the monthly SII batch',
          escenario:
            'At the end of the month you want to generate the issued invoices XML file for your company to review it before filing.',
          resultado:
            'Choose your Company, Fiscal Year, and Month, click Search, verify there are no errors in Holder or the invoices, click Generate XML for all valid, and then click Download month XML.',
        },
      ],
      consejos: [
        'This screen only generates and validates the XML against the official AEAT schema: it does not submit anything to the AEAT. An invoice showing as XML generated does not mean it has been filed with the tax agency.',
        'If the holder has errors (for example, a missing tax ID), the generate button remains disabled until the company details are fixed.',
        'Each SII batch corresponds to a single month: with Month = Full year you cannot use Download month XML.',
      ],
    },
  ],
}
