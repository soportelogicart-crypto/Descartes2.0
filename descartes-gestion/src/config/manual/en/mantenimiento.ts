import type { CapituloManual } from '../types'

export const capituloMantenimiento: CapituloManual = {
  id: 'mantenimiento',
  numero: '2',
  titulo: 'Maintenance',
  descripcion:
    'Master record management: customers, insurance companies, administrative centers, suppliers, items, classification, promotions, recurring delivery notes, stores, warehouses, workstations, payment methods, taxes, employees, users, and roles.',
  guias: [
    {
      id: 'mant-clientes',
      titulo: 'Customers: record, Tax ID validation, accounting account, and history',
      resumen:
        'How to find, create, and maintain customers, validate their Tax ID (NIF) and IBAN, synchronize their accounting account, and review their history and consumption.',
      rutas: ['/mantenimiento/clientes', '/mantenimiento/empresas'],
      etiquetas: [
        'customers',
        'companies',
        'nif',
        'cif',
        'nie',
        'tax id',
        'iban',
        'sepa',
        'accounting account',
        '430',
        'sync',
        'history',
        'communications',
        'gdpr',
        'factura-e',
        'dir3',
        'folder',
      ],
      pasos: [
        {
          titulo: 'Search in the grid or create a new customer',
          detalle:
            'Type under the Code, Company Name, NIF, Phone, or Postal Code columns to search the entire database (up to 200 matches; press Enter to reload). The Store column filters the loaded rows. Click New to add a customer or double-click (or click Record) on a row to open its details.',
        },
        {
          titulo: 'Fill in the required header fields',
          detalle:
            'In the record header, complete the four required fields: Code, Company Name, N.I.F., and Payment Method. When leaving the N.I.F. field, the application checks whether another active customer already has the same NIF and validates its format without blocking you from saving if you need to update another field.',
        },
        {
          titulo: 'Complete General Data, Marketing, and Billing',
          detalle:
            'In General Data, enter billing and shipping addresses, IBAN/SEPA mandate, phone numbers, specific email addresses (E-Mail, E-mail. Com., E-mail. Fac., E-mail. Alb.), and document language. In Marketing, configure agents, brokers, logistics, loyalty, price lists, discounts, the Authorizes commercial communications checkbox, and DIR3 codes if Factura-e is enabled. In Billing, set tax treatment, credit limit, VAT/surcharge/IRPF, insurer, and billing customer.',
        },
        {
          titulo: 'Create and synchronize the accounting account',
          detalle:
            'On the Billing tab, next to Accounting Account, click Create Account if the customer does not yet have a 430 account assigned. If you later change the company name, NIF, address, or payment method, click Sync to update the account in the chart of accounts.',
        },
        {
          titulo: 'Review history and top toolbar utilities',
          detalle:
            'Open the History tab to review customer documents without leaving the record. The top toolbar also provides Folder (in Descartes Electron, inside the shared folder), Statistics, Consumption, Contacts, Interests, and Address (additional addresses), as well as the |< < > >| navigation buttons.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Update fiscal address and Tax ID with accounting sync',
          escenario:
            'A customer changes their fiscal address and asks for upcoming invoices and journal entries to reflect the new details.',
          resultado:
            'Open the record, click Modify, update the address in General Data, click Save, and on the Billing tab click Sync next to Accounting Account.',
        },
      ],
      consejos: [
        'If the entered IBAN fails the check digit or valid length check, the application will warn you before saving to prevent SEPA rejections.',
        'The /mantenimiento/empresas route is reserved and currently appears empty; your company and branch fiscal data are managed under Maintenance > Stores.',
        'If you open Customers from an order, the Return to Order button appears after saving the new customer.',
      ],
    },
    {
      id: 'mant-aseguradoras-centros-admin',
      titulo: 'Insurance companies and administrative centers (DIR3 / Factura-e)',
      resumen:
        'Maintenance of insurance companies and DIR3 administrative centers required to issue Factura-e e-invoices to public administrations.',
      rutas: ['/mantenimiento/aseguradoras', '/mantenimiento/centros-administrativos'],
      etiquetas: [
        'insurance companies',
        'insurers',
        'insurance',
        'administrative centers',
        'dir3',
        'factura-e',
        'accounting office',
        'managing body',
        'processing unit',
        'proposing body',
      ],
      pasos: [
        {
          titulo: 'Manage insurance companies',
          detalle:
            'In Insurance Companies, filter under each column or switch the Active / All / Inactive selector. Click New or Record to open the form and fill in Code, Name, CIF, Address, Postal Code, City, Province, Phone, Email, and Active. You can also edit cells directly in the grid and click Save.',
        },
        {
          titulo: 'Create DIR3 administrative centers',
          detalle:
            'In Administrative Centers, use the search box or column filters to locate a center, or click New to create one. All fields are required: Code, Description, Address, Postal Code, City, Province, and Country (3-letter code, for example ESP).',
        },
        {
          titulo: 'Use postal code autocomplete',
          detalle:
            'In an administrative center record, entering the 5 digits of the Postal Code automatically fills in City and Province; if not found, you can enter them manually.',
        },
        {
          titulo: 'Link them on the customer record',
          detalle:
            'Once created, assign the Insurance Company on the customer\'s Billing tab and the administrative centers (Accounting Office, Managing Body, Processing Unit, and Proposing Body) on the customer\'s Marketing tab for Factura-e.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Set up a public administration customer for Factura-e',
          escenario:
            'A city council provides its DIR3 codes so it can receive electronic invoices.',
          resultado:
            'Create each code in Administrative Centers and then select them using the lookup icon on the customer\'s Marketing tab.',
        },
      ],
      consejos: [
        'In Administrative Centers, the code cannot be modified once the record is saved; double-check it before clicking Save.',
        'The insurance company set on the customer record takes priority over the store\'s default insurer on new orders and delivery notes.',
      ],
    },
    {
      id: 'mant-proveedores-y-ofertas',
      titulo: 'Suppliers and supplier offers',
      resumen:
        'Creation and maintenance of supplier records, synchronization of their accounting account, and management of special prices and purchase volume tiers.',
      rutas: ['/mantenimiento/proveedores', '/mantenimiento/oferta-proveedores'],
      etiquetas: [
        'suppliers',
        'vendors',
        'accounting account',
        '400',
        '410',
        'sync',
        'supplier offers',
        'volume tiers',
        'purchase discounts',
        'sii',
      ],
      pasos: [
        {
          titulo: 'Search for or create a supplier',
          detalle:
            'In Suppliers, type in the Code, Company Name, or NIF columns to search the entire database (up to 200 matches). Click New to create a record; if automatic numbering is enabled, the program assigns the next available code.',
        },
        {
          titulo: 'Fill in General Data, Parameters, and Comments',
          detalle:
            'In General Data, enter Company Name, NIF, Swift/IBAN, contact, fiscal address, warehouse address, phone numbers, and emails. In Parameters, configure Tax Treatment, SII Code, VAT/Surcharge/Agricultural Tax, Payment Method (required), Payment Days, the three discounts (Discount, Disc. 2, Disc. 3), Free Shipping Minimum, Transport Coeff., Acct. Code, Bank, A.E.C.O.C., Phytosanitary Passport, and Active. Use Comments for internal notes.',
        },
        {
          titulo: 'Synchronize accounting account and view related records',
          detalle:
            'With an account assigned in Acct. Code, click Sync to push record changes to the chart of accounts. From the top toolbar you can also open Statistics, Contacts, and Interests.',
        },
        {
          titulo: 'Configure offers and volume tiers in Supplier Offers',
          detalle:
            'In Supplier Offers, filter by Item, Supplier, Start Date, or End Date. Click New or Record to pick Item and Supplier (using the lookup button), set the Offer Period (Start Date and End Date), up to three discounts (Discount, Disc. 2, Disc. 3), and the Volume Tiers table with the base special price and up to 8 tiers of Units and Price.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Register a volume-based purchase price tier',
          escenario:
            'A supplier offers a special price starting at 50 units and a lower price starting at 200 units for the quarter.',
          resultado:
            'Create the record in Supplier Offers by selecting the item and supplier, enter Start Date and End Date, and fill in the 50 and 200 tiers under Volume Tiers before clicking Save.',
        },
      ],
      consejos: [
        'In Supplier Offers, the Item and Supplier fields are required and become locked after creation; to change the pair, create a new offer and delete the previous one.',
        'Verify that the IBAN and Tax Treatment are properly filled in before issuing payments or accounting transfers.',
      ],
    },
    {
      id: 'mant-articulos',
      titulo: 'Items: catalog, price lists, EAN, bill of materials, and stock',
      resumen:
        'Full management of the product catalog, prices, barcodes, bills of materials, quick label printing, and stock inquiry by warehouse.',
      rutas: ['/mantenimiento/articulos'],
      etiquetas: [
        'items',
        'products',
        'prices',
        'retail price',
        'price lists',
        'costs',
        'barcode',
        'ean',
        'bill of materials',
        'bom',
        'labels',
        'stock',
        'scan',
        'seed packets',
      ],
      pasos: [
        {
          titulo: 'Find items or open by scanner',
          detalle:
            'In the grid, type under Code, Description, Family, Tax, or Default Supplier to search the entire database (up to 200 matches; Price filters on screen). You can also use the Scan box (code or EAN + Enter) to open the item record directly.',
        },
        {
          titulo: 'Create an item with its required fields',
          detalle:
            'Click New (or double-click the * row) and complete the required fields: Code, Description, Macrofamily, Family, Subfamily, Grouping, Supplier, and Tax.',
        },
        {
          titulo: 'Configure General, Price Lists, Parameters, and Notes tabs',
          detalle:
            'Use General for classification, stock summary, order options, and restaurant settings; Price Lists for sales prices per tariff, special units/prices, and costs; Parameters for dimensions, packaging, purchase/sale blocks, status, and plant/garden data; and Notes for remarks.',
        },
        {
          titulo: 'Manage EANs, bill of materials, labels, and plant sheet',
          detalle:
            'Once the item is saved, use the top toolbar of the record: Bill of Materials (composition), EANs (multiple barcodes), Labels (quick printing), Sheet (botanical data), Inquiry (list to open other records), and Lock (direct access to blocks on the Parameters tab).',
        },
        {
          titulo: 'Review side panels and bulk-mark packets',
          detalle:
            'In the side panel of the record, check Stock by Warehouse (stock, pending, minimum, optimal, and statistics) and the Price Lists summary. In the grid, the Mark Packets / Lock Packets button enables or locks quick editing of the packet checkbox.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Link a second barcode and print labels',
          escenario:
            'A new batch of the same product arrives with a new manufacturer EAN and you need to label it.',
          resultado:
            'Find the item with Scan or by description, open EANs on the record toolbar to add the new barcode, and click Labels to launch quick printing.',
        },
      ],
      consejos: [
        'Save the item before opening Bill of Materials, EANs, Labels, or Sheet (plant data), as they require the item code to exist in the database.',
        'The Exceptions button on the record toolbar is currently marked as pending confirmation and does not perform any action yet.',
      ],
    },
    {
      id: 'mant-clasificacion-articulos',
      titulo: 'Item classification: macrofamilies, families, subfamilies, groupings, and activities',
      resumen:
        'Hierarchical classification structure for the item catalog and table of commercial activities with cost centers.',
      rutas: [
        '/mantenimiento/macrofamilias',
        '/mantenimiento/familias',
        '/mantenimiento/subfamilias',
        '/mantenimiento/agrupaciones',
        '/mantenimiento/actividades',
        '/mantenimiento/secciones',
        '/mantenimiento/subsecciones',
      ],
      etiquetas: [
        'macrofamilies',
        'families',
        'subfamilies',
        'groupings',
        'activities',
        'sections',
        'subsections',
        'cost center',
        'accounting account',
        'web id',
      ],
      pasos: [
        {
          titulo: 'Build the hierarchy from top to bottom',
          detalle:
            'Create Macrofamilies first (Code and Description), then Families linked to their Macrofamily, and finally Subfamilies linked to their Family. Also create any Groupings (Code and Description) you need.',
        },
        {
          titulo: 'Fill in accounting and web data on Families and Subfamilies',
          detalle:
            'In the Families and Subfamilies record, under Additional Data, you can enter Accounting Account, Web ID (up to Web ID 4 in Subfamilies), Inbound Transfer Account, and Outbound Transfer Account.',
        },
        {
          titulo: 'Maintain the Activities catalog',
          detalle:
            'In Activities, manage commercial activity codes (assignable to customers on their Marketing tab), including Code, Description, and the associated Cost Center via lookup.',
        },
        {
          titulo: 'Filter, print lists, or navigate records',
          detalle:
            'All of these screens share a grid with column filters, a List button to print/export, New, Record, and Delete buttons, and a record toolbar with Modify, Delete, Search, Save, Cancel, and |< < > >| navigation.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Add a new product line to the catalog',
          escenario:
            'You are going to start selling a new range and want items properly classified in reports and accounting transfers.',
          resultado:
            'Create the Macrofamily (if it does not exist), add the Family with its Accounting Account and the corresponding Subfamily, and you can then select them when creating items.',
        },
      ],
      consejos: [
        'The Sections (/mantenimiento/secciones) and Subsections (/mantenimiento/subsecciones) screens currently display a notice indicating they are pending implementation.',
        'Macrofamily, Family, Subfamily, and Grouping are required when creating any item.',
      ],
    },
    {
      id: 'mant-ofertas-campanas-descuentos',
      titulo: 'Customer offers, campaigns, commercial interests, and discount types',
      resumen:
        'Configuration of agreed prices per customer, information or voucher campaigns, commercial interest tags, and discount rules.',
      rutas: [
        '/mantenimiento/oferta-clientes',
        '/mantenimiento/campanas',
        '/mantenimiento/intereses-comerciales',
        '/mantenimiento/tipos-descuento',
        '/mantenimiento/tipos-calculo-fidelizacion',
      ],
      etiquetas: [
        'customer offers',
        'special prices',
        'campaigns',
        'vouchers',
        'mailings',
        'vat-free day',
        'commercial interests',
        'discount types',
        'gift',
        'loyalty',
      ],
      pasos: [
        {
          titulo: 'Create special prices in Customer Offers',
          detalle:
            'Click New, select Item and Customer with the lookup button, and enter the Special Price and, if applicable, up to 8 tiers in Volume Tiers (Units and Price). In the record you can review the Item Prices block (price lists and cost with and without VAT) and exclude up to 10 stores under Exclude application in the following Companies.',
        },
        {
          titulo: 'Configure Information, Voucher, or Mailing Campaigns',
          detalle:
            'In Campaigns, select the Campaign Type (Information, Vouchers, or Mailings), define Description, Notes, and the Parameters (Scope Type such as Item, Family, Macrofamily, Subfamily, New Customer, or Receipt Total; Multiple Voucher and Apply multiple to customer), Dates (Start Date, End Date, Valid From, and Valid To), Amounts (Discount Amount, Amount, Minimum Amount, and VAT-Free Day), and Notify (Alert Type, Multiple Alert, and Text Literals) blocks.',
        },
        {
          titulo: 'Add customers to a campaign',
          detalle:
            'In the campaign\'s Customers block, click Add Line (or Remove) and select each customer with the lookup button to track Notified, Issued, Redeemed, and Notes.',
        },
        {
          titulo: 'Define rules in Discount Types and Commercial Interests',
          detalle:
            'In Discount Types, create rules by code and Type (General, Items with a Macrofamily/Family/Subfamily/Item hierarchy tree, Section, Customer, Supplier, or Subsection), specifying Offer Period, % Discount, Amount Range (minimum and maximum), Gift (Gift Item, Quantity, and Stock Control), and Excluded Stores (up to 10). In Commercial Interests, maintain the list of codes and descriptions assigned to customers and suppliers.',
        },
        {
          titulo: 'Access loyalty calculation types',
          detalle:
            'The /mantenimiento/tipos-calculo-fidelizacion route automatically redirects to Settings > Loyalty (/configuracion/fidelizacion), where loyalty accumulation rules and engines are managed.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Launch a family discount excluding one store',
          escenario:
            'You want to apply a 10% discount to a specific family for one week, except at the outlet store.',
          resultado:
            'In Discount Types, create an Items-type record, check the family in the tree, fill in Start Date, End Date, and % Discount, add the outlet store under Excluded Stores, and click Save.',
        },
      ],
      consejos: [
        'In Campaigns, the Multiple Voucher, Apply multiple to customer, and Type selector options are only enabled when the Campaign Type is Vouchers.',
        'Remember to assign the Discount Type code on the Marketing tab of the customers you want it to apply to.',
      ],
    },
    {
      id: 'mant-albaranes-periodicos',
      titulo: 'Recurring delivery notes: templates and scheduled generation',
      resumen:
        'Scheduling of repeating delivery notes based on Sales template documents, with frequency control, pause, and manual generation.',
      rutas: ['/mantenimiento/albaranes-periodicos'],
      etiquetas: [
        'recurring delivery notes',
        'periodic',
        'subscriptions',
        'maintenance fees',
        'template',
        'frequency',
        'generate now',
      ],
      pasos: [
        {
          titulo: 'Review the active store and scheduled templates',
          detalle:
            'The screen displays the Active Store and the grid with customer, company name, template document, status, frequency, last generation, next generation, and amount. Use the search bar or column filters to locate a recurring charge.',
        },
        {
          titulo: 'Add a new recurring template',
          detalle:
            'Click New Template to create a new Sales document as the base, or click Existing Document to open the Register Existing Document modal, search for a Sales Quote or Delivery Note (by Customer, Type, or Document No.), and select the row.',
        },
        {
          titulo: 'Set frequency and base date',
          detalle:
            'Choose a Frequency Preset (Weekly 7 days, Monthly, Bimonthly, Quarterly, Annual, or Custom… in days) and the Base Date (last generation). The program calculates Next Generation by adding months if the value is a multiple of 30, or days otherwise.',
        },
        {
          titulo: 'Edit, pause, open template, or generate immediately',
          detalle:
            'With a row selected, you can click Edit (to change frequency, base date, or Active), Pause / Resume (stops generation without deleting the template), Open Template (opens the original document in Sales), Generate Now (creates the delivery note immediately and shows the Open in Sales → link), or Remove.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Schedule a monthly maintenance fee',
          escenario:
            'A customer is billed for the same service every month based on a delivery note already created in Sales.',
          resultado:
            'Click Existing Document, select that delivery note, choose the Monthly preset, adjust the Base Date, and click Save; whenever needed, you can use Generate Now to issue the delivery note and open it in Sales.',
        },
      ],
      consejos: [
        'Generate Now requires creation permission in manual billing and that the template document exists in Sales.',
        'If you only want to temporarily stop a recurring service, use Pause instead of Remove to keep the configuration.',
      ],
    },
    {
      id: 'mant-tiendas-y-almacenes',
      titulo: 'Stores and warehouses',
      resumen:
        'Fiscal, operational, and counter configuration for each store or branch, along with stock warehouse maintenance.',
      rutas: ['/mantenimiento/tiendas', '/mantenimiento/almacenes'],
      etiquetas: [
        'stores',
        'branches',
        'company',
        'sii',
        'counters',
        'series',
        'logo',
        'commercial registry',
        'warehouses',
        'web stock',
        'cost center',
      ],
      pasos: [
        {
          titulo: 'Filter and open a store record',
          detalle:
            'In Stores, filter by Code, Name, NIF, City, or Phone and choose Active, All, or Inactive. Click New or Record to open the details.',
        },
        {
          titulo: 'Configure the five Store tabs',
          detalle:
            'Complete General Data (identification, NIF, address, contact, document literals, and logos/order item), Billing (SII, taxes, VAT options, currencies, discounts, series, and price lists), Parameters (headquarters, copies, purchases and lists, stock and sales, automatic code generation, labels, and vouchers), Parameters II (texts and paths), and Literals.',
        },
        {
          titulo: 'Review and adjust Counters',
          detalle:
            'On the top toolbar of the store record, click Counters to view or adjust the last number used for receipts, purchase and sales delivery notes, transfers, invoices, deferred invoices, credit notes, orders, barcodes, customers, and suppliers.',
        },
        {
          titulo: 'Create and configure Warehouses',
          detalle:
            'In Warehouses, add each warehouse with a required numeric Code and Description. On its record, check the applicable options (External, Direct Reservation, Central, Automatic Transfer, Consolidates Web Stock, Expenses, Active) and enter the Cost Center in the Accounting section.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Set up a new store with its main warehouse',
          escenario:
            'You are opening a second point of sale with independent stock.',
          resultado:
            'First create the warehouse in Warehouses, then add the branch in Stores, assign that warehouse to it, and review its series and Counters before starting to sell.',
        },
      ],
      consejos: [
        'Only modify Counters if you are certain of the last issued number, to avoid gaps or duplicates in numbering.',
        'In Warehouses, you can deactivate an active warehouse without losing its history by viewing it later with the Inactive or All filter.',
      ],
    },
    {
      id: 'mant-puestos-y-parametros',
      titulo: 'Workstations and this computer\'s parameters',
      resumen:
        'Definition of registers and workstations with their printers and peripherals, and linking the current computer to its company, workstation, and warehouse.',
      rutas: ['/mantenimiento/puestos-trabajo', '/mantenimiento/puestos/parametros'],
      etiquetas: [
        'workstations',
        'registers',
        'pos',
        'workstation parameters',
        'printer',
        'receipts',
        'cash drawer',
        'scale',
        'card terminal',
        'customer display',
        'computer',
      ],
      pasos: [
        {
          titulo: 'Create or edit a workstation',
          detalle:
            'In Workstations, filter by Code, Description, or Cash Count Store and click New or Record to open the details.',
        },
        {
          titulo: 'Configure printers, receipts, and peripherals in General Data',
          detalle:
            'On the General Data tab, assign Cash Count Store, Receipts printer (Windows printer), Slip / 2nd printer, and Labels printer, end feed, columns, and copies. Configure Receipt Options (Auto Receipt, VAT Included, Active Drawer), Peripherals (customer display, cash drawer, scale port, scanner, card reader, electronic cash drawer), Assignment (price list, keyboard, salesperson, and user), and Receipt Literals (1 to 9).',
        },
        {
          titulo: 'Adjust document printers and POS options in General Data II',
          detalle:
            'In General Data II, configure Printer Assignment for each document type (delivery notes, quotes, invoices, payment receipts, orders, and labels), Options (Return to Cashier, Auto Close, Tablet Mode, Hide menu in POS and restaurant), and Additional Data (card terminal, terminal no., and QR URL).',
        },
        {
          titulo: 'Link this PC in Workstation Parameters',
          detalle:
            'Open Workstation Parameters (/mantenimiento/puestos/parametros) to see the active Computer, Company, Workstation, and Warehouse on this machine. Click Configure This Computer or Reconfigure This Computer to change the assignment.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Move a laptop from store 01 to the register at store 02',
          escenario:
            'You move a backup computer to another store and need it to sell and deduct stock from the new branch.',
          resultado:
            'Go to Workstation Parameters, click Reconfigure This Computer, select company/store 02 and the corresponding workstation, and confirm.',
        },
      ],
      consejos: [
        'In Descartes Electron, the computer configuration is saved on the PC\'s disk (clearing the cache does not delete it). In the web version, it is stored on the server linked to the computer identifier.',
        'If you enable Hide menu in POS and restaurant in General Data II, the POS and restaurant screen will open full-screen without the side menu.',
      ],
    },
    {
      id: 'mant-formas-pago-impuestos',
      titulo: 'Payment methods and taxes',
      resumen:
        'Configuration of collection and payment methods, due dates, Factura-e data, and IBAN, as well as VAT rates, equivalence surcharge, and accounting accounts.',
      rutas: ['/mantenimiento/formas-pago', '/mantenimiento/impuestos'],
      etiquetas: [
        'payment methods',
        'collection',
        'payment',
        'cash count',
        'due dates',
        'factura-e',
        'iban',
        'taxes',
        'vat',
        'surcharge',
        'equivalence',
        'exempt',
      ],
      pasos: [
        {
          titulo: 'Create or review Payment Methods',
          detalle:
            'In Payment Methods, filter by Code or Description and choose Active, All, or Inactive. Click New or Record and enter Code and Description (required).',
        },
        {
          titulo: 'Define due dates, cash count, and classification',
          detalle:
            'On the General Data tab, configure Parameters (Abbreviation, Change, No. of Decimals, No. of Installments, Days to First Due Date, Days Between Due Dates, Receipt Copies, and Order), Options (such as whether it counts toward cash count), and Classification (Type: Cash, Card, Check, Bank Transfer, Voucher, or Other; Grouping; Collection or Payment C/P/A; Accounting Account; and Note).',
        },
        {
          titulo: 'Complete the Factura-e tab',
          detalle:
            'If you issue electronic invoices, open the Factura-e tab and select the official Payment Method code (from 01 Cash to 19 Card Payment) along with the IBAN, bank, branch, and bank address where applicable (for example, for bank transfers).',
        },
        {
          titulo: 'Configure VAT rates in Taxes',
          detalle:
            'In Taxes, click New or Record and complete Code, Description, and % VAT (required) in General Data, plus % Surcharge (equivalence surcharge), Accounting Accounts (Acct. Code, Input Intra., Output Intra., Web ID), and the R.E. A.G. & P., VAT Exempt, and Active checkboxes.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Configure bank transfer for Factura-e',
          escenario:
            'You need electronic invoices paid by bank transfer to include code 04 and your company\'s bank account.',
          resultado:
            'Open the Bank Transfer payment method, switch to the Factura-e tab, select 04 - Bank Transfer (company account), enter the IBAN, and click Save.',
        },
      ],
      consejos: [
        'Check that register payment methods (such as cash or card) have the count toward cash count option enabled so the daily closing balances.',
        'In Taxes, if you need to change percentages on a rate already used in historical records, it is better to create a new code and mark the old one inactive.',
      ],
    },
    {
      id: 'mant-trabajadores-usuarios-roles',
      titulo: 'Employees, users, and permission roles',
      resumen:
        'Management of store and sales staff, role definitions with their per-module permission matrix, and user accounts with multi-store access.',
      rutas: ['/mantenimiento/trabajadores', '/mantenimiento/usuarios', '/mantenimiento/roles'],
      etiquetas: [
        'employees',
        'salespeople',
        'agents',
        'operators',
        'technicians',
        'commissions',
        'schedule',
        'users',
        'password',
        'roles',
        'permissions',
        'multi-store',
      ],
      pasos: [
        {
          titulo: 'Create Roles and assign their permission matrix',
          detalle:
            'In Roles, click New, enter Code and Name, and save the role. Once the role is created, use the Permissions matrix organized by module (Maintenance, Purchases, Labels, Sales, Billing, Reports, and POS) to check the allowed actions or the All checkbox, then click Save Permissions.',
        },
        {
          titulo: 'Create Users and personal preferences',
          detalle:
            'In Users, click New or Record and fill in the required fields: Code, Name, Role, and Password, plus Active. You can choose Language, Theme Color, whether to show Menu Help, and check authorized stores under Other Stores.',
        },
        {
          titulo: 'Register Employees linked to a user',
          detalle:
            'In Employees, click New or Record and complete the required fields: Code, Description/Name, Linked User, and at least one checked type (Agent, Salesperson, Operator, or Technician).',
        },
        {
          titulo: 'Complete commissions, card, and employee shifts',
          detalle:
            'In the employee record you can add their Commission percentage, numeric password on creation, Card number, discrepancy concept (Con.Des), two schedule shifts (Start Time / End Time and Start Time 2 / End Time 2), and Notes.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Onboard a new cashier with access only to POS and sales',
          escenario:
            'A new store employee needs to process sales at the register without seeing billing or settings.',
          resultado:
            'Verify or create the Cashier role in Roles with permissions for POS and Sales and click Save Permissions; then create their account in Users with that role, and finally create their record in Employees checking Salesperson and linking it to that user.',
        },
      ],
      consejos: [
        'In Roles, changes to the permission matrix are saved with the Save Permissions button (separate from the Save button for the role\'s basic data).',
        'In Employees, the password entered during creation must be strictly numeric.',
      ],
    },
  ],
}
