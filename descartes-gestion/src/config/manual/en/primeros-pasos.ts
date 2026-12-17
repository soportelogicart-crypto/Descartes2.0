import type { CapituloManual } from '../types'

export const capituloPrimerosPasos: CapituloManual = {
  id: 'primeros-pasos',
  numero: '1',
  titulo: 'Getting started',
  descripcion:
    'Initial setup, sign-in, main screen, top bar, tabs, contextual help (F1), release notes, and offline mode.',
  guias: [
    {
      id: 'primeros-pasos-instalacion',
      titulo: 'Initial setup and database connection',
      resumen:
        'How to link the computer to a company and configure the SQL Server or MySQL database connection on first launch.',
      rutas: ['/instalacion', '/configuracion/base-datos'],
      etiquetas: [
        'setup',
        'installation',
        'database',
        'sql server',
        'mysql',
        'connection',
        'company',
        'key',
        'link pc',
        'server',
      ],
      pasos: [
        {
          titulo: 'Link this PC to a company',
          detalle:
            'In the "This PC" block, enter the "This PC identifier" (company identifier) and the "Key" provided when the installation was created, then click "Save on this PC". Changing this link only affects that computer.',
        },
        {
          titulo: 'Choose the engine and connection type',
          detalle:
            'Under "Database engine", select "SQL Server" or "MySQL". If you choose SQL Server, indicate under "Connection type" whether it is "Local / network server" or "Cloud database".',
        },
        {
          titulo: 'Fill in the server details',
          detalle:
            'Complete the server or URL (for example, localhost, .\\SQLEXPRESS, or the network address), the "Database name", username, and password. For SQL Server, you can check "Trust server certificate".',
        },
        {
          titulo: 'Test the connection',
          detalle:
            'Click "Test" to verify that the API connects properly to the server. If the test succeeds, the "Connection details" block displays the detected server and database.',
        },
        {
          titulo: 'Connect and prepare the tables',
          detalle:
            'Click "Connect and prepare" to update the required tables and prepare administrator access. When finished, you will see the initial credentials (default ADM / admin123) and the "Go to login" button.',
        },
        {
          titulo: 'Create a second installation (optional)',
          detalle:
            'If you need a second database on the same API server, enter an identifier in the "New installation" block and click "Create installation" to generate its key and link the computer.',
        },
      ],
      ejemplos: [
        {
          titulo: 'First launch on a store computer',
          escenario:
            'You open Descartes 2.0 on a new PC that is not yet linked to any company and has no connection configured.',
          resultado:
            'The program automatically takes you to the setup screen. You enter the company identifier and SQL Server details, click "Connect and prepare", and when finished, access the login screen using the "Go to login" button.',
        },
      ],
      consejos: [
        'If "This PC" is empty, clicking "Test" or "Connect and prepare" modifies the shared production database for computers without an identifier.',
        'If a valid connection already exists and you do not change the server, database, or user, you can leave the password blank to keep the one saved on the server.',
        'If a notice appears indicating that table updates are missing, click "Connect and prepare" before trying to sign in.',
      ],
    },
    {
      id: 'primeros-pasos-login',
      titulo: 'Sign-in and workstation setup',
      resumen:
        'How to sign in with your username and password and assign the company and workstation the first time you log in from a computer.',
      rutas: ['/login'],
      etiquetas: [
        'login',
        'sign in',
        'user',
        'password',
        'key',
        'company',
        'workstation',
        'computer',
        'session',
      ],
      pasos: [
        {
          titulo: 'Enter the company (web browser only)',
          detalle:
            'If you access from a web browser, enter the identifier provided by your vendor in the "Company" field. In the desktop app (Electron), this field does not appear because the computer is already linked.',
        },
        {
          titulo: 'Enter username and password',
          detalle:
            'Type your "Username" and "Password" and click "Sign in". In the desktop app, the program automatically suggests the last user who signed in on that installation.',
        },
        {
          titulo: 'Configure the computer the first time',
          detalle:
            'If the computer does not yet have a workstation assigned, the "This computer configuration" window opens upon signing in. In a browser, enter a fixed "This computer identifier" (for example, POS21); on desktop, the PC name is detected automatically.',
        },
        {
          titulo: 'Select Company and Workstation',
          detalle:
            'Choose the "Company" (store) and "Workstation" from the dropdowns and click "Save". In a browser, if that identifier already existed on the server, leaving the field automatically restores its configuration.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Switch companies in the web browser',
          escenario:
            'You have been working in company A from the browser and now need to sign in to company B.',
          resultado:
            'On the sign-in screen, you enter company B\'s identifier and your credentials; the program closes the company A session first and opens the new session.',
        },
      ],
      consejos: [
        'In the desktop app, the workstation configuration is saved on the PC\'s disk and is not lost even if the cache is cleared.',
        'In the web browser, if you clear browser data, re-enter the same "This computer identifier" to recover the company and workstation saved on the server.',
      ],
    },
    {
      id: 'primeros-pasos-entorno',
      titulo: 'Main screen, top bar, and side menu',
      resumen:
        'How to navigate the home screen, use the side menu, and make the most of the top bar controls.',
      rutas: ['/'],
      etiquetas: [
        'home',
        'main screen',
        'side menu',
        'top bar',
        'shared folder',
        'administrator',
        'sign out',
        'settings',
        'compact menu',
      ],
      pasos: [
        {
          titulo: 'Review the top bar',
          detalle:
            'On the left you will see the title of the current screen. On the right you will find the active store (or store selector), the "Shared folder" icon if configured, the database name, the "? Help" button, and your username along with your role (for example, Administrator).',
        },
        {
          titulo: 'Open modules from the side menu',
          detalle:
            'Use the menu on the left to expand the sections available according to your permissions: Maintenance, Purchases, Labels, Sales, Invoicing, Inventory, Reports, What\'s New, POS, Restaurant (if enabled), and Utilities. Hovering over options shows tooltips if you have them enabled.',
        },
        {
          titulo: 'Use Shared folder from the top bar',
          detalle:
            'If the company has a shared folder configured, click the yellow folder icon in the top bar to open the file explorer in a pop-up window. Click "×" or press Escape to close it.',
        },
        {
          titulo: 'Access Settings and sign out',
          detalle:
            'At the bottom of the side menu you have the "Settings" and "Sign out" buttons. Clicking "Sign out" ends your session, clears open tabs, and returns to the sign-in screen.',
        },
        {
          titulo: 'Compact menu and full-screen mode in POS',
          detalle:
            'If the store has "Compact menu" enabled, the side menu collapses into an icon strip that you can expand with the "☰" button. In POS or Restaurant, if the workstation has "Hide menu in POS" enabled, the side menu is hidden and the top bar shows the "☰ Menu" (to return home) and "Sign out" buttons.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Check whether a user has permission for a module',
          escenario:
            'A cashier tries to open a report or section for which their role does not have permission.',
          resultado:
            'Options without permission appear disabled in the side menu. If they try to access directly via a link, they are returned to the home screen with a red warning and an "Understood" button.',
        },
      ],
      consejos: [
        'If a menu section appears dimmed and cannot be clicked, it means your role does not have view permission for that module.',
        'The SII option under Invoicing only appears if the active store has "Declares SII" checked in its record.',
      ],
    },
    {
      id: 'primeros-pasos-pestanas',
      titulo: 'Tab navigation and switching stores',
      resumen:
        'How to switch between multiple open screens using the tab bar and change the active store when working in multi-store mode.',
      rutas: ['/'],
      etiquetas: [
        'tabs',
        'switch store',
        'multi-store',
        'store selector',
        'close tab',
        'workstation',
      ],
      pasos: [
        {
          titulo: 'Open and switch tabs',
          detalle:
            'Each screen you open from the menu is automatically added to the tab bar below the header, up to a maximum of 8 open tabs at once. Click any tab to return to it without losing your query state.',
        },
        {
          titulo: 'Grouping lists and detail records',
          detalle:
            'The Sales, Purchases (delivery notes, orders, invoices, pending stock), Items, Customers, and Stock report modules reuse a single tab for their list and detail records, preventing the bar from filling up with duplicate tabs.',
        },
        {
          titulo: 'Close tabs safely',
          detalle:
            'Only the active tab shows the "×" button to close it, which prevents accidental closures on touchscreens. On workstations with a mouse, double-clicking a tab closes all other tabs.',
        },
        {
          titulo: 'Switch stores from the top bar',
          detalle:
            'If your workstation has more than one store assigned, you will see a dropdown in the top bar with the store names. Select another store to change the working context and update the screens to that store.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Check another store without signing out',
          escenario:
            'A manager is reviewing sales in Store 01 and wants to check the status of Store 02.',
          resultado:
            'They select Store 02 in the top bar dropdown and the views automatically update to display Store 02\'s data.',
        },
      ],
      consejos: [
        'When 8 tabs are already open and you open a ninth, the program automatically closes the oldest tab that is not the active one.',
        'If your workstation only has one store assigned, the top bar shows the store name as static text instead of a dropdown.',
      ],
    },
    {
      id: 'primeros-pasos-ayuda-novedades',
      titulo: 'Help manual (F1) and What\'s New',
      resumen:
        'How to open contextual help from any screen, search guides or print the manual as PDF, and check the latest program updates.',
      rutas: ['/ayuda', '/novedades'],
      etiquetas: [
        'help',
        'manual',
        'f1',
        'search help',
        'print pdf',
        'whats new',
        'release notes',
        'changes',
        'updates',
      ],
      pasos: [
        {
          titulo: 'Open contextual help with F1 or the Help button',
          detalle:
            'From any screen, press the F1 key or click the "? Help" button in the top bar. The manual opens directly to the guide related to the screen you were working on.',
        },
        {
          titulo: 'Search the manual and browse chapters',
          detalle:
            'Type keywords in the top search bar (for example: invoice, sync, tax ID, stock, receipt) or browse the chapter index on the left. If you switch guides, you can return to your screen\'s guide using the "Go to help for your screen" button.',
        },
        {
          titulo: 'Go to the screen or print to PDF',
          detalle:
            'Use the "Open screen →" button at the top of a guide to go directly to the module being explained. If you want to save or print the documentation, click "Print / PDF (this guide)" or "Print / PDF (full manual)".',
        },
        {
          titulo: 'Check program updates',
          detalle:
            'In the side menu, click "What\'s New" to view the history of recent improvements and changes ordered from newest to oldest.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Resolve a quick question without leaving the module',
          escenario:
            'You are on an invoicing screen and want to review the steps before running a process.',
          resultado:
            'You press F1, the manual opens in a new tab with the guide for that screen, and when you finish reading, you return to your previous tab without losing the data you entered.',
        },
      ],
      consejos: [
        'If a guide includes screenshots, you can click on the image to enlarge it.',
        'The "What\'s New" section is displayed in the language configured for your session (Spanish, Catalan, or English).',
      ],
    },
    {
      id: 'primeros-pasos-sin-conexion',
      titulo: 'Working offline and pending sales',
      resumen:
        'How the desktop app alerts you when internet is lost, which operations remain available in local mode, and how to review sales pending submission.',
      rutas: ['/'],
      etiquetas: [
        'offline',
        'no connection',
        'local mode',
        'pending sales',
        'sync',
        'retry',
        'export',
        'electron',
      ],
      pasos: [
        {
          titulo: 'Identify the connection status in the top banner',
          detalle:
            'In the desktop app (Electron), if there is a network issue, a banner appears at the top of the window: red ("OFFLINE — Working in local mode"), yellow ("Unstable connection to the server"), blue while sales are being sent once internet is restored, or orange if there are pending sales with errors or requiring sign-in.',
        },
        {
          titulo: 'Read the connection outage notice',
          detalle:
            'When the connection is lost, a window appears indicating what works in local mode: POS sales paid in cash, closing as a delivery note for credit customers (with a provisional number until sent), and read-only lookup of items and customers. Click "Understood" or "Go to POS".',
        },
        {
          titulo: 'Review the pending sales queue',
          detalle:
            'When there are pending or failed sales, click the "Pending sales" button in the top banner to open the "Sales pending submission" window showing the provisional number, date, amount, and status of each operation.',
        },
        {
          titulo: 'Retry or export pending sales',
          detalle:
            'When the connection returns, sales are sent automatically and a notice displays the assigned receipt numbers. If any fail, use "Retry" on its row, "Retry all", or "Export" to save a backup copy.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Internet outage during peak hours at the POS',
          escenario:
            'The store\'s internet line goes down while you are checking out customers at the register from the desktop app.',
          resultado:
            'The red banner and local mode notice appear. You keep taking cash payments with provisional numbering; when internet returns, the banner turns blue, sends the receipts automatically, and confirms the range of official numbers assigned.',
        },
      ],
      consejos: [
        'In local mode, card payments on the workstation itself, vouchers, loyalty, parked receipts, and the rest of the management menus are not available.',
        'If the store uses TicketBAI, the notice will inform you that offline sales are not allowed.',
        'If a notice appears saying the computer clock does not match the server clock, check the Windows date and time to avoid sync issues.',
      ],
    },
  ],
}
