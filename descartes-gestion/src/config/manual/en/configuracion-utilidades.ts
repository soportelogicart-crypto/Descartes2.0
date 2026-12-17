import type { CapituloManual } from '../types'

export const capituloConfiguracionUtilidades: CapituloManual = {
  id: 'configuracion-utilidades',
  numero: '8',
  titulo: 'Settings, Utilities & Troubleshooting',
  descripcion:
    'Preferences, document templates, database connection, card terminal, shared folder, loyalty programs, SMTP email, Excel import/export, Factusol, and troubleshooting common issues.',
  guias: [
    {
      id: 'configuracion-y-utilidades',
      titulo: 'Settings panel, language, and color',
      resumen:
        'Access all system configuration screens and customize your user\'s language, menu bar color, and menu tooltips.',
      rutas: ['/configuracion', '/configuracion/preferencias'],
      etiquetas: [
        'settings',
        'preferences',
        'language',
        'color',
        'theme',
        'menu bar',
        'menu tooltips',
        'catalan',
        'spanish',
        'english',
      ],
      pasos: [
        {
          titulo: 'Open the Settings panel',
          detalle:
            'Go to Settings to see the available cards: Language & color, Delivery notes & invoices, Receipts, Labels, Database, Integrated card terminal, Shared folder, Email, Data import, and Loyalty. Cards marked Coming soon (Printers & peripherals, Computer / workstation) are not active yet.',
        },
        {
          titulo: 'Open Language & color',
          detalle:
            'Click the Language & color card to open your personal preferences. Changes are saved to your user profile and applied immediately.',
        },
        {
          titulo: 'Select the interface language',
          detalle:
            'In the Language block, click Català, Castellano, or English to switch the application text.',
        },
        {
          titulo: 'Choose the menu bar color',
          detalle:
            'Under Menu bar color, select one of the available themes: Blue, Green, Maroon, Violet, Amber, or Graphite.',
        },
        {
          titulo: 'Enable or disable menu tooltips',
          detalle:
            'Check or uncheck Menu tooltips depending on whether you want to show or hide brief descriptions when hovering over menu options.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Visually distinguish two users or workstations',
          escenario:
            'A manager wants to quickly tell their management session apart from the regular cashier\'s session.',
          resultado:
            'They go to Settings -> Language & color, select Maroon, and their session changes immediately without affecting other users.',
        },
      ],
      consejos: [
        'Language, color, and menu tooltip preferences are saved per user, not per computer.',
        'From any settings sub-screen, you can return to the main panel by clicking "← Settings".',
      ],
    },
    {
      id: 'configuracion-plantillas-documentos',
      titulo: 'Delivery note, invoice, receipt, and label templates',
      resumen:
        'Design, duplicate, activate, import, and export A4 document templates, 80 mm thermal receipts, and item or order labels per company.',
      rutas: [
        '/configuracion/documentos',
        '/configuracion/albaranes',
        '/configuracion/tickets',
        '/configuracion/etiquetas',
      ],
      etiquetas: [
        'templates',
        'documents',
        'delivery notes',
        'invoices',
        'receipts',
        'labels',
        'order label',
        'designer',
        'base layout',
        'print receipt',
        'json',
      ],
      pasos: [
        {
          titulo: 'Choose the template area',
          detalle:
            'From Settings, open Delivery notes & invoices (A4 formats: Delivery note, Cash invoice, Credit invoice, Credit note, Quote, Purchase order, Purchase delivery note, Customer order, and Payment receipt), Receipts (80 mm Receipt), or Labels (Item label and Order label (envelope)).',
        },
        {
          titulo: 'Select or create a template',
          detalle:
            'In the left list, select an existing template or click "＋ New template" (or "New" at the top). When creating one, choose the Type, the Base layout if multiple are available, and for labels, the Size in millimeters. You can also duplicate the current one with "Save as…" without overwriting the original.',
        },
        {
          titulo: 'Edit the design and check the preview',
          detalle:
            'Edit Name and Description and use the Design, Preview, and JSON tabs to adjust blocks and check the result. When there are pending changes, you will see the "Unsaved changes" notice.',
        },
        {
          titulo: 'Save and activate the template',
          detalle:
            'Click "Save" to update the template on the current company\'s server and "Activate" to set it as the default design for its type. Use "Delete" to remove the selected template after confirmation.',
        },
        {
          titulo: 'Test printing on 80 mm receipts',
          detalle:
            'In Settings -> Receipts, select a Windows printer in the Printer dropdown and click "Test receipt" to send a test print to the thermal printer from Descartes Electron.',
        },
        {
          titulo: 'Import, export, or restore the base layout',
          detalle:
            'Use "Export" to download the current template as JSON and "Import" to load a JSON file into the workstation\'s company (if the package contains a single template, you can check "Activate after import"). If a newer base layout notice appears, click "Base layout" and then "Save" to adopt it.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Create a new 50x30 mm item label',
          escenario:
            'You need a different label format for a campaign without losing your current design.',
          resultado:
            'Go to Settings -> Labels, click "New", choose Type "Item label", Size "50×30", enter a name, and click "Create". Adjust the blocks in Design, save, and click "Activate" if you want to make it the company default.',
        },
      ],
      consejos: [
        'Templates are saved per company; the workstation\'s company must be configured.',
        'Clicking "Base layout" and saving replaces any custom adjustments made to that template with the standard design.',
        'For labels, "Activate" sets the company default template; you can assign a specific one per workstation in Workstations -> General II -> Item labels or Workstations -> Printers -> Order labels.',
        'To test a thermal receipt, you need to run Descartes Electron and choose a real Windows printer.',
      ],
    },
    {
      id: 'configuracion-base-datos',
      titulo: 'Database connection and installations',
      resumen:
        'Link this PC to a specific installation or company, configure the SQL Server or MySQL connection, and update the table structure when needed.',
      rutas: ['/configuracion/base-datos'],
      etiquetas: [
        'database',
        'connection',
        'installation',
        'sql server',
        'mysql',
        'server',
        'identifier',
        'key',
        'schema',
        'tables',
      ],
      pasos: [
        {
          titulo: 'Link this PC to its installation',
          detalle:
            'In the This PC block, enter the Identifier for this PC and the Company key, then click "Save on this PC". Changing this link only affects the current computer.',
        },
        {
          titulo: 'Configure the engine and server',
          detalle:
            'Select the Database engine (SQL Server or MySQL). If you choose SQL Server, also specify the Connection type (Local / network server or Cloud database) and whether to check "Trust server certificate".',
        },
        {
          titulo: 'Enter database credentials',
          detalle:
            'Fill in the server or URL, Database name, username, and password. If the connection already worked with the same details, you can leave the password blank to keep the one saved on the server (in XAMPP with MySQL, root usually has no password).',
        },
        {
          titulo: 'Test the connection and prepare tables',
          detalle:
            'Click "Test" to verify access and review "Connection details". If the table structure needs updating or it is a first-time installation, click "Connect & prepare"; when a new installation finishes, the initial credentials and the "Go to login" button will appear.',
        },
        {
          titulo: 'Create an additional installation if needed',
          detalle:
            'To register a second database on the same API server, enter an Identifier in the New installation block, fill in the connection details in the form, and click "Create installation".',
        },
      ],
      ejemplos: [
        {
          titulo: 'Update tables after a program upgrade',
          escenario:
            'When opening Settings -> Database, the notice "Table changes are missing. Click «Connect & prepare»." appears.',
          resultado:
            'Verify that the server and database are correct and click "Connect & prepare". The system applies the pending schema changes and confirms the database is ready.',
        },
      ],
      consejos: [
        'If "This PC" has no assigned identifier, the "Test" and "Connect & prepare" buttons modify the general configuration used by computers without an identifier.',
        'Saving a new link in "This PC" logs out the current session and reloads the application to enter the chosen company.',
      ],
    },
    {
      id: 'configuracion-datafono',
      titulo: 'Integrated card terminal',
      resumen:
        'Configure integrated payments with a Sermepa/Redsys TPV-PC card terminal or via a communication DLL on the current Descartes Electron computer.',
      rutas: ['/configuracion/datafono'],
      etiquetas: [
        'card terminal',
        'tef',
        'redsys',
        'sermepa',
        'tpv-pc',
        'pinpad',
        'card',
        'dll',
        'port',
        'demo mode',
      ],
      pasos: [
        {
          titulo: 'Enable the card terminal and set the operating mode',
          detalle:
            'Open Settings -> Integrated card terminal in Descartes Electron. Check "Enable payment via integrated card terminal" and, if you want to run tests without real charges, check "Demo mode (TefDemo): does not make a real charge".',
        },
        {
          titulo: 'Configure Communication parameters',
          detalle:
            'Select the Communication type (TefCentro): 0 · BS, 1 · 4B, 2 · BS EMV, 3 · DRS, 4 · Clear One, or 6 · Sermepa / Redsys TPV-PC. The Connector field is filled automatically. Complete Version (TefVersion), TPV-PC Terminal (TefTerminal), and Maximum response time (30, 60, 120, or 180 seconds).',
        },
        {
          titulo: 'Enter Redsys credentials or the DLL path',
          detalle:
            'If you use Sermepa / Redsys TPV-PC, fill in Merchant number (TefComercio) and POS key (TefClave). If you use another center, specify the Communication DLL path.',
        },
        {
          titulo: 'Fill in the physical Pinpad details',
          detalle:
            'Enter Provider, Brand, Model, and Port (TefPuerto), using the serial or USB format for your terminal.',
        },
        {
          titulo: 'Test the connection and save',
          detalle:
            'Click "Test connection" to verify that the card terminal responds properly, then click "Save" to store the configuration on this computer.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Test a Redsys terminal before taking real payments',
          escenario:
            'You installed a USB pinpad at the register and want to verify communication without charging a real card.',
          resultado:
            'Enable the card terminal, check "Demo mode (TefDemo)", enter TefComercio, TefClave, TefTerminal, and TefPuerto, click "Test connection", and save. Once everything responds properly, uncheck demo mode and save again.',
        },
      ],
      consejos: [
        'This screen only works in Descartes Electron; data is saved in the workstation\'s local JSON, so you must configure it on each PC with a card terminal.',
        'For security, the POS key is not shown again when reloading the screen: leave it blank if you do not want to change it.',
        'Redsys production and test URLs are internal and switch automatically when enabling or disabling demo mode.',
      ],
    },
    {
      id: 'configuracion-carpeta-compartida',
      titulo: 'Shared folder on local network',
      resumen:
        'Define a shared network folder for documents and images across the entire installation and manage its files from the built-in explorer.',
      rutas: ['/configuracion/carpeta-compartida'],
      etiquetas: [
        'shared folder',
        'local network',
        'unc',
        'documents',
        'images',
        'explorer',
        'files',
        'upload files',
      ],
      pasos: [
        {
          titulo: 'Prepare the shared folder in Windows',
          detalle:
            'On the host PC, share a folder in Windows with write permission for the workstations on the local network.',
        },
        {
          titulo: 'Enter the network path',
          detalle:
            'Open Settings -> Shared folder from Descartes Electron. On the host PC you can click "Choose folder on this PC…"; on other computers type the UNC network path directly (for example, \\\\PC-POS\\Descartes).',
        },
        {
          titulo: 'Test access before saving',
          detalle:
            'Click "Test" to verify that the computer has read and write access. The "Save" button is only enabled once the path passes the test.',
        },
        {
          titulo: 'Save or remove the configuration',
          detalle:
            'Click "Save" to apply the path to the entire installation. If you later want to remove the shared folder, clear the path text and click "Save".',
        },
        {
          titulo: 'Manage files from the Explorer',
          detalle:
            'Once the path is saved, the Explorer panel appears, where you can browse subfolders, click "Upload files…", create subfolders with "Create folder", open documents with "Open", delete items with "Delete", and refresh with "Refresh".',
        },
      ],
      ejemplos: [
        {
          titulo: 'Share quotes and images between register and office',
          escenario:
            'You want both the register PC and the administration PC to access the same documents folder.',
          resultado:
            'On the host PC, share the folder in Windows, select it with "Choose folder on this PC…", click "Test", and then "Save". Both computers see the same files in the Explorer.',
        },
      ],
      consejos: [
        'This screen only works in Descartes Electron on the workstation PC.',
        'Do not use mapped drive letters like Z: because they only exist on one computer; always use UNC network paths (\\\\COMPUTER\\Folder).',
        'The "Delete" button only removes a folder if it is empty; deleted files cannot be recovered.',
      ],
    },
    {
      id: 'configuracion-fidelizacion',
      titulo: 'Loyalty: programs, exclusions, and semi-annual vouchers',
      resumen:
        'Choose the store\'s active loyalty model, exclude specific stores or items, and manage points calculation, club balance, or semi-annual voucher issuance.',
      rutas: ['/configuracion/fidelizacion', '/mantenimiento/tipos-calculo-fidelizacion'],
      etiquetas: [
        'loyalty',
        'points',
        'semi-annual voucher',
        'club balance',
        'exclusions',
        'club promotions',
        'issue vouchers',
        'calculation types',
      ],
      pasos: [
        {
          titulo: 'Select the active model for your store',
          detalle:
            'In Settings -> Loyalty, select the radio button in the Use column for the program you want to apply to sales: Semi-annual voucher, Points, euro balance, or Club balance.',
        },
        {
          titulo: 'Configure stores that do not earn points',
          detalle:
            'In the stores table, check "No points" for locations that should not accumulate points or participate in the semi-annual voucher. This does not clear the selected model.',
        },
        {
          titulo: 'Adjust the Points (1 / €) model',
          detalle:
            'If you choose Points, click "Edit" to configure the Calculation block (% of sale and Minimum sale amount), the Redemption block (Redemption multiple and Value per point (€)), and the Excluded items tree. Review the Summary block and click "Save".',
        },
        {
          titulo: 'Configure and issue the Semi-annual voucher',
          detalle:
            'If you choose Semi-annual voucher, click "Edit" to adjust the voucher % and Excluded items, then save. To settle a period manually, check Company, From, and To, click "Preview" to review the list of customers and amounts, and then click "Issue vouchers" (check "Force if this period was already generated" only if you need to re-run an already settled period).',
        },
        {
          titulo: 'Manage Club balance, promotions, and monthly report',
          detalle:
            'If you use Club balance, click "Edit exclusions" and "Save" for the excluded items tree. Under "POS promotions" you can create promotions (Name, %, From, To, and "Add / save") or remove them with "Delete", and under "Monthly report" click "Refresh current month" to see new members, generated balance, redeemed balance, and expired balance.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Preview and issue end-of-semester vouchers',
          escenario:
            'You use Semi-annual voucher at 3% and want to review how much each customer gets before creating the vouchers.',
          resultado:
            'Check the From and To dates for the semester, click "Preview" to review the table of customers, points, and voucher amount, and once everything matches, click "Issue vouchers".',
        },
      ],
      consejos: [
        'The Points model accumulates on the customer record and is redeemed as a direct discount at sale; it does not create records in the Vouchers screen. Only Semi-annual voucher generates loyalty vouchers (type M).',
        'In the Excluded items tree, checking a parent level automatically excludes everything under it.',
        'Semi-annual vouchers are also generated automatically once when opening the program at the start of January and July.',
        'To modify the configuration you need edit permission on customers, and to click "Issue vouchers" you need create permission on sales vouchers.',
      ],
    },
    {
      id: 'configuracion-correo',
      titulo: 'SMTP email for sending documents',
      resumen:
        'Configure your user\'s SMTP email account to send orders, delivery notes, and invoices directly from Descartes without opening another program.',
      rutas: ['/configuracion/correo'],
      etiquetas: [
        'email',
        'mail',
        'smtp',
        'ssl',
        'starttls',
        'port',
        'sender',
        'cc',
        'send invoices',
      ],
      pasos: [
        {
          titulo: 'Enable the account',
          detalle:
            'Open Settings -> Email and check "Use this account when sending invoices and documents" in the Usage section.',
        },
        {
          titulo: 'Fill in the Server details',
          detalle:
            'Enter the SMTP server, Port (for example, 25, 465, or 587 depending on your provider), and check SSL or STARTTLS if your mail server requires it.',
        },
        {
          titulo: 'Complete the Account details',
          detalle:
            'Enter Username, Password, Sender name, Sender email, and, if you want to receive an automatic copy of sent emails, an address in Copy (CC).',
        },
        {
          titulo: 'Test sending and save',
          detalle:
            'Click "Test send" in the top bar to verify that the SMTP connection works and, once delivery is confirmed, click "Save".',
        },
      ],
      ejemplos: [
        {
          titulo: 'Set up the corporate administration email',
          escenario:
            'An admin staff member wants to send PDF invoices from their own corporate account with a copy to the department.',
          resultado:
            'They enter their SMTP server, port with STARTTLS, username, password, sender email, and Copy (CC) address, click "Test send", and save.',
        },
      ],
      consejos: [
        'Each user saves their own SMTP configuration; changes here do not affect other users.',
        'The password is not shown again after saving: leave it blank when editing other fields if you do not want to change it.',
        'If you use port 25 without encryption, leave both SSL and STARTTLS unchecked.',
      ],
    },
    {
      id: 'configuracion-importacion',
      titulo: 'Bulk data import from Excel',
      resumen:
        'Load master data for a new company or full migration tables from an Excel .xlsx file with a mandatory dry-run simulation first.',
      rutas: ['/configuracion/importacion'],
      etiquetas: [
        'import',
        'excel',
        'xlsx',
        'template',
        'migration',
        'simulation',
        'bulk upload',
        'csv',
        'error report',
      ],
      pasos: [
        {
          titulo: 'Download the right template',
          detalle:
            'In Settings -> Data import, block "1. Download template", click "New company template (.xlsx)" (master data: taxes, payment methods, warehouses, stores, salespeople, workstations, macrofamilies, families, subfamilies, suppliers, items, POS keyboards, customers, and counters) or "Migration template (.xlsx)" (adds full tables such as sales, Verifactu invoices, stock, and barcodes).',
        },
        {
          titulo: 'Fill in the Excel file following the structure',
          detalle:
            'Check the "Instructions" sheet in the downloaded workbook. Columns marked with * are required, and codes or unique values must not be repeated within the same sheet.',
        },
        {
          titulo: 'Upload the .xlsx file and review the preview',
          detalle:
            'In "2. Upload filled Excel", select your .xlsx file. You will see the count of rows read, warnings if permission is missing for any sheet, and a dropdown with a preview of the first 5 rows per sheet.',
        },
        {
          titulo: 'Run the mandatory simulation',
          detalle:
            'In "3. Simulate and import", click "Simulate (does not save)". The system validates in batches without writing anything and shows the Simulation result table (Sheet, Rows, Would create, Skipped, and With error).',
        },
        {
          titulo: 'Review errors and import the data',
          detalle:
            'If errors or warnings appear, click "Download report (CSV)" to review them all. Fix the Excel file and repeat the simulation, or click "Import" (or "Import only valid rows" if you prefer to load only the valid rows).',
        },
      ],
      ejemplos: [
        {
          titulo: 'Initial catalog and customer upload',
          escenario:
            'You are launching a new store with 600 items and 200 customers prepared in Excel.',
          resultado:
            'Download "New company template (.xlsx)", fill in the needed sheets, upload the file, click "Simulate (does not save)", fix 3 duplicate codes found in the CSV, and finally click "Import".',
        },
      ],
      consejos: [
        'Only .xlsx files are accepted (not .xls or .csv).',
        'Records that already exist in the database are skipped and not modified; on the Counters sheet, they are only updated if the number in Excel is higher.',
        'If a sheet is not processed, check the permissions notice: you need create permission in the corresponding module (or edit permission on stores for Counters).',
        'Migrations with full tables are sent in batches and may take several minutes; do not close the window while progress is running.',
      ],
    },
    {
      id: 'utilidades-excel',
      titulo: 'Excel utilities: item catalog and POS keyboard',
      resumen:
        'Export the item catalog or the POS touch keyboard layout to Excel for bulk editing, then re-import them after validation.',
      rutas: ['/utilidades', '/utilidades/catalogo-excel', '/utilidades/teclado-excel'],
      etiquetas: [
        'utilities',
        'excel catalog',
        'excel keyboard',
        'export excel',
        'import excel',
        'items',
        'families',
        'pos keyboard',
        'keys',
      ],
      pasos: [
        {
          titulo: 'Export the Catalog to Excel',
          detalle:
            'In Utilities -> Catalog in Excel, click "Export to Excel" to download an .xlsx workbook with the Macrofamilies, Families, Subfamilies, and Items sheets.',
        },
        {
          titulo: 'Edit the catalog following the rules',
          detalle:
            'Each row is identified by its code: if it exists it is updated, and if it does not exist it is created. An empty cell does not erase the current value, columns with gray headers are informational and ignored, dates use YYYY-MM-DD format, and Yes/No fields use SI or NO. Do not rename headers or sheets.',
        },
        {
          titulo: 'Validate and apply the catalog import',
          detalle:
            'In block "2. Import", choose the .xlsx file (you can remove it with "Remove"), click "Check", and review the New, Modified, and Errors table. If there are 0 errors, click "Apply import" and confirm the prompt.',
        },
        {
          titulo: 'Export and import the Keyboard in Excel',
          detalle:
            'In Utilities -> Keyboard in Excel, select "All keyboards" or a specific keyboard in the Keyboard dropdown and click "Export to Excel". The workbook includes the Keys, Keyboards, and Instructions sheets.',
        },
        {
          titulo: 'Edit keys and apply after validation',
          detalle:
            'Each row in Keys identifies keyboard, level, and position with types Item, Text, Group, Family, Subfamily, or Delete (anything not in the workbook is left untouched). Upload the .xlsx, click "Check", and if there are no errors, click "Apply import".',
        },
      ],
      ejemplos: [
        {
          titulo: 'Update prices for an item family from Excel',
          escenario:
            'You want to raise the price of 150 items and create 10 new SKUs in one go.',
          resultado:
            'Export the catalog in Utilities -> Catalog in Excel, edit the prices of existing rows, add the 10 new rows at the bottom, validate with "Check", and save with "Apply import".',
        },
      ],
      consejos: [
        'If validation finds even a single error, no changes are saved; fix the rows listed in the report and click "Check" again.',
        'To import the catalog you need edit permission on items; to import the keyboard you need edit permission on POS.',
        'In Keyboard in Excel, Family or Subfamily keys update automatically with products from the catalog. Dish add-ons are not imported from this workbook.',
      ],
    },
    {
      id: 'utilidades-factusol',
      titulo: 'Sales export for Factusol',
      resumen:
        'Generate a ZIP file containing FAC.xlsx and LFA.xlsx ready to import sales into Factusol, tracking already-exported sales and previous batches.',
      rutas: ['/utilidades/factusol'],
      etiquetas: [
        'factusol',
        'utilities',
        'export sales',
        'zip',
        'fac.xlsx',
        'lfa.xlsx',
        'batches',
        'regenerate',
      ],
      pasos: [
        {
          titulo: 'Check the period and pending sales',
          detalle:
            'In Utilities -> Sales for Factusol, enter the From and To dates (optional) and click "Refresh" to view the Sales, Exported, and Pending cards with their totals.',
        },
        {
          titulo: 'Choose which sales to include',
          detalle:
            'In the Export block, select "Only unexported sales" (recommended to avoid duplicating already-sent sales) or "All sales in the period" if you need a complete file.',
        },
        {
          titulo: 'Generate the ZIP for Factusol',
          detalle:
            'Click "Generate ZIP" to download the compressed file with FAC.xlsx (headers) and LFA.xlsx (lines). Included sales are marked as exported and a new batch is recorded.',
        },
        {
          titulo: 'View or regenerate previous batches',
          detalle:
            'Under "Generated batches", review the history (Batch, Date, User, Type, Period, Documents, Lines, and Amount). If you need to re-download a previous export without changing the sales status, click "Regenerate" on its row.',
        },
        {
          titulo: 'Import the files into Factusol',
          detalle:
            'Unzip the archive into a folder; in Factusol go to Utilities › Imports › .XLSX Files, select that folder, set Start row to 2, and enable Check structure.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Weekly export without duplicating receipts',
          escenario:
            'Every Monday you send the previous week\'s sales to Factusol, and on Wednesday you need the same file again because it was deleted by mistake.',
          resultado:
            'On Monday you generate the ZIP with "Only unexported sales". On Wednesday you go to Generated batches and click "Regenerate" on Monday\'s batch to get the exact same ZIP without altering the sales status.',
        },
      ],
      consejos: [
        'All customers are sent with code 1 in the files generated for Factusol.',
        'If the From date is later than To, the "Generate ZIP" button is disabled and an error notice appears.',
      ],
    },
    {
      id: 'incidencias-frecuentes',
      titulo: 'Help manual and troubleshooting common issues',
      resumen:
        'How to use the built-in help manual and verified solutions for the most common connection, session, restaurant, tax ID (NIF), and cash closing notices.',
      rutas: ['/ayuda'],
      etiquetas: [
        'troubleshooting',
        'errors',
        'issues',
        'help',
        'manual',
        'api',
        'offline',
        'no connection',
        'session',
        'restaurant',
        'nif',
        'cash count',
        'closing',
        'no permission',
      ],
      pasos: [
        {
          titulo: 'Use the built-in Help manual',
          detalle:
            'In Help, type keywords in the top search bar to filter guides, click "Go to help for your screen" if you came from another view, use "Open screen →" to jump to the corresponding module, or click "Print / PDF (this guide)" / "Print / PDF (full manual)" to save as PDF.',
        },
        {
          titulo: 'Notice: "Could not contact the API. Check that Apache (XAMPP) is running." or "No connection to the server"',
          detalle:
            'Cause: the computer cannot reach the API server (no internet, local network failure, or Apache service stopped). Solution: check the computer\'s network and, if you use a local XAMPP server, verify that Apache is running before retrying.',
        },
        {
          titulo: 'Offline mode ("OFFLINE — Working in local mode. Cash POS and lookups only.")',
          detalle:
            'In Descartes Electron, if the network drops and the workstation has local data downloaded (and the store does not use TicketBAI), you can keep ringing up cash POS sales or closing credit delivery notes with a provisional number (OFF-…). When the network returns, sales are sent automatically; if any fail or "Log in again to send them." appears, click "Pending sales" in the top banner to use "Retry", "Retry all", or "Export".',
        },
        {
          titulo: 'Notice: "The session belongs to another installation. Please log in again."',
          detalle:
            'Cause: the active server session belongs to a different company/installation identifier than the one configured on this computer. Solution: log out and log back in with your user, or check the identifier in Settings -> Database.',
        },
        {
          titulo: 'Notice: "Restaurant features are not enabled in this store"',
          detalle:
            'Cause: the selected store does not have the restaurant module enabled. Solution: go to Maintenance -> Stores, open the store record, and check the restaurant option.',
        },
        {
          titulo: 'Yellow warning on customer tax ID (NIF)',
          detalle:
            'Cause: the customer record validates the check digit for Spanish NIF, NIE, and CIF ("NIF with incorrect check letter…", "CIF with incorrect check digit…", or invalid format). Solution: fix any typo; the warning does not block saving other changes to the record. Note that if another active customer has the same NIF you will see "Duplicate NIF", and issuing invoices requires a valid NIF and legal name.',
        },
        {
          titulo: 'Blocks when counting or closing cash and "No permission" options',
          detalle:
            'If closing the register shows "You must count the session before closing it", enter the cash count first. If "Session with no movements. Confirm closing with forzar=true if you wish to continue." appears, check "Force close (session with no movements)" in the form and click "Confirm close". If you see "Session already counted: no cash in/out allowed until closing", close the session or redo the count if you have permission. For options disabled with "No permission", ask an administrator to review your role\'s permissions.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Internet outage in the middle of a register shift',
          escenario:
            'The store router goes down and the notice "Connection to the server was lost" appears with the red "OFFLINE" banner.',
          resultado:
            'Click "Go to POS" and keep selling in cash with provisional OFF- receipts. When the router comes back online, the blue "Connection restored. Sending sales" banner syncs sales automatically; if any end up with an error, retry them from "Pending sales".',
        },
      ],
      consejos: [
        'If a store uses TicketBAI, you will see "This store uses TicketBAI: offline sales are not allowed." and must wait for the network to return before taking payments.',
        'If the outage modal shows "This computer\'s clock does not match the server\'s. Check the date and time.", fix the Windows clock before continuing to sell.',
        'In offline mode, the local card terminal, vouchers, loyalty, parked receipts, and management menus not stored in the local copy are unavailable.',
      ],
    },
  ],
}
