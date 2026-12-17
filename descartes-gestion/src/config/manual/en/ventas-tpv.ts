import type { CapituloManual } from '../types'

export const capituloVentasTpv: CapituloManual = {
  id: 'ventas-tpv',
  numero: '3',
  titulo: 'Sales and POS',
  descripcion:
    'Daily till operations, payments, loyalty, reprinting, quick lookup, delivery notes, orders, cash counts, vouchers, custom orders, and ABC analysis.',
  guias: [
    {
      id: 'tpv-venta-cobro',
      titulo: 'POS: quick sale, checkout, loyalty, and till functions',
      resumen:
        'Complete point-of-sale checkout workflow: adding lines via touchscreen or barcode scanner, customer assignment, paying with cash, card, or vouchers, loyalty, and till utilities.',
      rutas: ['/tpv'],
      etiquetas: [
        'pos',
        'till',
        'quick sale',
        'receipt',
        'checkout',
        'card terminal',
        'card',
        'cash',
        'change',
        'split payment',
        'reprint',
        'loyalty',
        'points',
        'club',
        'gift voucher',
        'credit note',
        'return',
        'receipt to invoice',
        'parked sale',
        'cash drawer',
        'configure buttons',
      ],
      pasos: [
        {
          titulo: 'Open a sale and add items',
          detalle:
            'Press NEW SALE (if there is not already an OPEN SALE). Add items by tapping group and product keys on the touchscreen keyboard (use ◄ BACK or the home icon to return from a group), scanning with the barcode gun into the CODE / DESCRIPTION field, or pressing SEARCH or KEYBOARD. If an item has required or optional add-ons, the keyboard will guide you with NEXT ► and EXIT.',
        },
        {
          titulo: 'Adjust quantities, prices, discounts, and notes',
          detalle:
            'Before tapping an item you can enter the QUANTITY on the numeric keypad. On any selected line in the left panel use QTY +, QTY −, PRICE, DISC., DESCRIPTION, NOTE, or DELETE LINE. Press VIEW RECEIPT to review the full receipt on screen or VOID SALE to cancel the open receipt.',
        },
        {
          titulo: 'Identify the customer (optional)',
          detalle:
            'Press CUSTOMER to assign a regular customer instead of a quick sale. If the customer has a shared folder configured, the FOLDER button will appear. When a customer is identified and online, at checkout the POS automatically checks for loyalty vouchers, redeemable points, or club balance/vouchers (and offers club sign-up if applicable).',
        },
        {
          titulo: 'Checkout, split payment, vouchers, or card terminal',
          detalle:
            'Press PAY. Select the document type (RECEIPT, QUOTE, INVOICE, or DELIVERY NOTE if the customer has credit) and the PAYMENT METHOD. You can press EXACT or type the tendered amount to calculate change; entering an amount lower than the total activates split payment and lets you pick the SECOND PAYMENT METHOD. When paying with a voucher, enter the VOUCHER NO. and press Check (if a balance remains, choose the remaining payment method). With a payment method linked to an integrated card terminal, pressing PAY AND FINISH sends the amount to the pinpad.',
        },
        {
          titulo: 'Print, email, and reprint receipts',
          detalle:
            'After completing checkout you can print or email the document from the SALE COMPLETED window, or use the REPRINT button on the confirmation bar to print the last receipt again. From OTHER FUNCTIONS → RECEIPT LOOKUP you can search receipts, invoices, delivery notes, quotes, or offline receipts (OFF-) to view them, press REPEAT SALE, or open PRINT / EMAIL.',
        },
        {
          titulo: 'Use OTHER FUNCTIONS at the till',
          detalle:
            'Open OTHER FUNCTIONS to: park or resume sales with PARK RECEIPT and RETRIEVE PARKED RECEIPT; process returns with CREDIT NOTE (and refund to the pinpad by entering AUT and the last 4 digits CLR from the original receipt if paid by card terminal); issue a GIFT VOUCHER; convert a paid receipt with RECEIPT TO INVOICE; open the drawer with OPEN DRAWER; or customize the touchscreen with CONFIGURE BUTTONS and NEW KEYBOARD.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Split payment with a loyalty voucher and card',
          escenario:
            'A regular customer makes a €45.00 purchase, has a €5.00 loyalty voucher, and wants to pay €20.00 in cash and the rest by card.',
          resultado:
            'When pressing PAY, select cash, enter 20 on the numeric keypad, and choose card as the SECOND PAYMENT METHOD. When pressing PAY AND FINISH, accept the €5.00 loyalty voucher prompt; the remaining balance is charged on the card terminal and the receipt is issued with the discount applied.',
        },
        {
          titulo: 'Park a sale to serve the next customer',
          escenario:
            'A customer forgot a product in the store with 6 lines already scanned on the receipt.',
          resultado:
            'Press OTHER FUNCTIONS → PARK RECEIPT to free the till, check out the next customer, and then go to OTHER FUNCTIONS → RETRIEVE PARKED RECEIPT to resume the saved sale.',
        },
      ],
      consejos: [
        'Without an internet connection you cannot charge via the integrated card terminal or apply loyalty/club discounts; offline receipts receive provisional OFF- numbering and can be viewed later in RECEIPT LOOKUP.',
        'If you are processing a card terminal refund, keep the original slip handy so you can enter the AUT code and the last 4 digits (CLR) when prompted.',
        'You need POS edit permissions to access CONFIGURE BUTTONS or issue a GIFT VOUCHER.',
      ],
    },
    {
      id: 'tpv-consulta-rapida',
      titulo: 'POS: quick lookup for items and customers',
      resumen:
        'Fast search for item prices by price list and customer details from the POS, working both online with server data and offline with local workstation data.',
      rutas: ['/tpv/consulta'],
      etiquetas: [
        'pos',
        'lookup',
        'offline',
        'no connection',
        'prices',
        'price list',
        'items',
        'customers',
        'ean',
        'tax id',
      ],
      pasos: [
        {
          titulo: 'Choose the lookup tab',
          detalle:
            'Select the Items tab to check references, families, VAT, and prices, or the Customers tab to search records by code, name, tax ID, city, phone, and assigned price list.',
        },
        {
          titulo: 'Enter the search text',
          detalle:
            'Type at least 2 characters in the top search box: code, EAN, or description under Items; code, name, tax ID, or phone under Customers. Results appear automatically as you type.',
        },
        {
          titulo: 'Switch the price list',
          detalle:
            'On the Items tab you can change the Price list selector (1 to 9) to immediately check the price for each tier. Blocked items are shown dimmed in the list.',
        },
        {
          titulo: 'Check the data source',
          detalle:
            'Check the banner under the header: it indicates whether you are viewing Server data or Local data (with the date and time of the workstation\'s last sync when working offline).',
        },
      ],
      ejemplos: [
        {
          titulo: 'Check a price list 2 price during a network outage',
          escenario:
            'A customer asks for the price of an item on price list 2 while the workstation is offline.',
          resultado:
            'Open Customer and item lookup, keep the Items tab active, switch Price list to 2, and scan or type the EAN. You will see the price stored in the workstation\'s last local copy.',
        },
      ],
      consejos: [
        'When working offline, keep in mind that local data reflects the last sync and may not include recent price changes made on the server.',
      ],
    },
    {
      id: 'ventas-listado-albaranes',
      titulo: 'Sales: list, new sale, record, and finalization',
      resumen:
        'Browsing and filtering sales documents, creating delivery notes, quotes, receipts, or invoices from back-office, credit notes, and converting a receipt to an invoice.',
      rutas: ['/ventas', '/ventas/nuevo', '/ventas/:empresa/:tipo/:albaran'],
      etiquetas: [
        'sales',
        'delivery note',
        'delivery notes',
        'new sale',
        'quote',
        'receipt',
        'invoice',
        'finalize',
        'classify',
        'to invoice',
        'credit note',
        'commissions',
        'down payments',
        'barcode',
        'quick sale',
      ],
      pasos: [
        {
          titulo: 'Search sales in the list',
          detalle:
            'In Sales, use the left Search panel to filter by Barcode (store + delivery note scanner, which opens the document directly if it belongs to your store), Store, Order-creating company, From/To dates, Workstation (till/POS), Salesperson, Customer, Document type (Delivery note, Quote, Invoice, Receipt), and Status (B, D, F, G). You can also type in the filter row under each column (Delivery note, Customer, and Invoice search the entire database), sort by clicking column headers, and press Clear filters.',
        },
        {
          titulo: 'Create a sale in 3 steps',
          detalle:
            'Press New sale (or New on the record toolbar). Follow the wizard: 1. Store, 2. Customer (choose Search customer, New customer, or Quick sale with customer ZZZZZZZZZ, where name, tax ID, phone, and address are saved only on the document), and 3. Items.',
        },
        {
          titulo: 'Add lines, commissions, and down payments',
          detalle:
            'Enter item codes with Enter (or F4 to search), add rows with + Line, use Sort by zone if lines include zones, and type NO in the code field for comment lines. If applicable, expand Document commissions to adjust supplier or commission agents, record down payments in the header, and select Delivery (Pickup or Courier) if the document includes a job envelope.',
        },
        {
          titulo: 'Finalize and classify the document',
          detalle:
            'Press Save to keep a draft or Save and finalize / Finalize to classify the document in the Finalize document dialog as Delivery note, Quote, Receipt, or Invoice. If applicable, enter a Partial advance, select the Payment method, or pay with a voucher using Voucher no. and Check.',
        },
        {
          titulo: 'View, duplicate, print, credit, or convert receipt to invoice',
          detalle:
            'From an open sale use the top toolbar to navigate (|<, <, >, >|), Edit, Delete, Print, duplicate the contents into a new delivery note with Another sale, or generate a return with Credit. On a closed receipt, press Edit to fill in customer, tax ID, and legal name if missing, and then To invoice to create the offsetting negative receipt and the cash invoice.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Convert a till receipt into a cash invoice',
          escenario:
            'A customer returns the next day with their receipt and requests an invoice with their tax details.',
          resultado:
            'Find the receipt in Sales (by barcode or Invoice filter), open it, and press To invoice. Fill in or select the customer, tax ID, and legal name and confirm: the original receipt is kept, an offsetting negative receipt is created, and the cash invoice is issued without charging again or moving stock.',
        },
      ],
      consejos: [
        'For cash customers (payment method counted in cash count), closing as a delivery note is not allowed except for custom orders with an envelope; the system will warn you in the Finalize document dialog.',
        'If the customer does not have a valid tax ID and legal name, you can only finalize as Receipt or Quote until tax details are completed.',
        'When scanning a barcode in Sales, if the delivery note belongs to another store the app will warn you on screen instead of opening it by mistake.',
      ],
    },
    {
      id: 'ventas-pedidos-clientes',
      titulo: 'Customer orders: creation, footers, down payments, and delivery notes',
      resumen:
        'Full customer order lifecycle: searching, creating with number reservation, reusable footer texts, commissions, down payments, and generating delivery notes.',
      rutas: ['/ventas/pedidos', '/ventas/pedidos/nuevo', '/ventas/pedidos/:empresa/:pedido'],
      etiquetas: [
        'orders',
        'customer order',
        'new order',
        'footers',
        'quote footers',
        'notes',
        'down payments',
        'to deliver',
        'generate delivery note',
        'all pending',
        'commissions',
        'csv',
      ],
      pasos: [
        {
          titulo: 'Filter orders and export lists',
          detalle:
            'In Orders, filter by Store, From/To dates, Workstation (till/POS), Salesperson, Customer, Reference, Customer reference, Postal code, Status (Open or Closed), or check Pending delivery. Press Search, double-click a row to open it, or use List and Commissions to download data as CSV.',
        },
        {
          titulo: 'Create an order by reserving a number',
          detalle:
            'Press New order. In step 1. Store, choose the store and press Enter or Reserve no. to assign the order number. In 2. Customer, press Enter or Search customer, then proceed to 3. Lines to enter the items.',
        },
        {
          titulo: 'Configure header, reusable footers, commissions, and down payments',
          detalle:
            'On the Details tab, fill in notes and manage common footer texts with Save footer (providing a name) and Delete. Once the order is saved, add installments in the down payments panel to see the Paid on account and Pending balance amounts. If commission agents are involved, open the Commissions tab to set a supplier and fixed amount or up to two employees with a percentage or amount.',
        },
        {
          titulo: 'Edit lines and prepare quantities to deliver',
          detalle:
            'In edit mode, use New line, Sort by zone, and Fill to deliver (or manually edit the To deliver column on each row). You can also export the order detail with Excel and save changes with Save order.',
        },
        {
          titulo: 'Generate the sales delivery note',
          detalle:
            'With the order saved and open, press Generate delivery note (or Delivery note on the top toolbar) to deliver the quantities entered in the To deliver column, or press All pending to generate a delivery note for everything still outstanding. Once a sale has been generated, you will see the link under Last sale.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Deliver an order in two partial shipments',
          escenario:
            'An order has 10 units requested, but only 4 are delivered today and the customer left €100.00 on account.',
          resultado:
            'Enter 4 in the To deliver column, press Save order, and then Generate delivery note. The order remains OPEN with 6 units pending; when the rest arrives, press All pending to generate the second delivery note.',
        },
      ],
      consejos: [
        'Always save the order before pressing Generate delivery note; while in edit mode the delivery note button stays disabled.',
        'A CLOSED order cannot generate new delivery notes.',
      ],
    },
    {
      id: 'ventas-arqueo-caja',
      titulo: 'Cash count and cash count breakdown',
      resumen:
        'Till counting by workstation and session, recording cash inflows and outflows, closing with an opening float, and viewing detailed or summarized cash count breakdowns.',
      rutas: ['/ventas/arqueo', '/ventas/arqueo/desglose'],
      etiquetas: [
        'cash count',
        'till closing',
        'session',
        'counted',
        'expected',
        'discrepancy',
        'cash in',
        'cash out',
        'opening float',
        'bank drop',
        'cash drawer',
        'cash count breakdown',
        'thermal',
      ],
      pasos: [
        {
          titulo: 'View the till session',
          detalle:
            'In Cash count, select the Workstation (the Cash count store is taken automatically from the workstation) and the Session number, then press Search. You will see the status (Open, Open (counted), or Closed), start and end dates, cashier, and counts of receipts, invoices, inflows, and outflows.',
        },
        {
          titulo: 'Record cash inflows or outflows during the shift',
          detalle:
            'With the session open, press Cash in to record a Cash inflow or Gift voucher, or Cash out to record Payments or a Cash withdrawal (prints a slip on the receipt printer). You also have Open drawer for the physical cash drawer connected to the printer.',
        },
        {
          titulo: 'Enter the physical count',
          detalle:
            'Press Enter count (or Repeat count if you need to correct it before closing) and type the actual amount in the Counted column for each payment method. If you use a compatible electronic cash drawer (Cashlogy, PayDesk, or OPOS), press Read drawer. Review Expected (theoretical), Counted (physical), and Difference (Counted − Expected), then press Confirm Counted.',
        },
        {
          titulo: 'Close the till session',
          detalle:
            'Press Close session. In the Close till session dialog, review the cash discrepancy, choose the Cash payment method, and enter the Bank drop and Carry-over to next session (opening float), which will automatically carry over as an inflow into the new session.',
        },
        {
          titulo: 'Print and export the cash count or view the breakdown',
          detalle:
            'From Cash count you can output Print screen, PDF report, Excel, or Thermal print. For detailed auditing go to Cash count breakdown, configure Options (Detailed or Summary format, Subtotal by Date, Workstation, Session, or Salesperson, Reservations, and Delivery notes) and Ranges (store, workstation, session, date, salesperson, customer, delivery note, and payment method), press Search, and export with Print (thermal), PDF / A4, or Excel.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Daily close leaving a float for the next day',
          escenario:
            'At the end of the day expected cash is €650.00, the physical count matches, and €150.00 is left in the till as change while €500.00 is withdrawn for the bank.',
          resultado:
            'Press Enter count, confirm €650.00 in cash with Confirm Counted, and then press Close session entering 500.00 in Bank drop and 150.00 in Carry-over to next session (opening float). The next session starts with €150.00 recorded as an inflow.',
        },
      ],
      consejos: [
        'Payment methods excluded from cash count appear dimmed and are not included in Expected, Counted, or Difference totals.',
        'The Enter count, Repeat count, Cash in/out, and Close session actions depend on your cash count module permissions and the session status.',
      ],
    },
    {
      id: 'ventas-situacion-control',
      titulo: 'Sales overview, collections & payments, and void log',
      resumen:
        'Daily monitoring and control screens: quick till totals by session or dates, list of collection and payment movements, and log of lines voided on the POS.',
      rutas: ['/ventas/situacion', '/ventas/cobros-pagos', '/ventas/anulaciones'],
      etiquetas: [
        'sales overview',
        'till totals',
        'cash',
        'collections and payments',
        'movements',
        'voids',
        'void log',
        'cashier',
        'reason',
      ],
      pasos: [
        {
          titulo: 'Check the sales overview',
          detalle:
            'In Sales overview, choose Search by Session or Dates, select a specific Workstation or All, and enter the Session number or From/To range. Press Search to see the summary of Receipts, Invoices, the first Total, Delivery notes, the second Total, accumulated Cash, and the table of sessions or workstations.',
        },
        {
          titulo: 'Review the Collections and Payments list',
          detalle:
            'In Collections and Payments, filter by Type (All, Collection, or Payment), Payment method, Workstation, and From/To dates, then press Search. The table classifies movements according to the payment method configuration (C = collection, P = payment) and displays amount, date, workstation, company, document type, and delivery note.',
        },
        {
          titulo: 'Audit the Void log',
          detalle:
            'In Void log, filter by From/To dates, Cashier code, and Reason, then press Search. This read-only screen lists lines voided from the POS with date, item, quantity, amount, reason, cashier, workstation, table, and session.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Check weekend takings across all workstations',
          escenario:
            'You want to know how many receipts, invoices, and how much cash all tills totaled from Friday to Sunday.',
          resultado:
            'Open Sales overview, switch Search by to Dates, select Workstation: All, set From and To to those dates, and press Search. You will get consolidated totals and the breakdown for each session started in that period.',
        },
      ],
      consejos: [
        'In Sales overview by dates, sessions starting within the selected range are totaled (showing up to the 300 most recent in the detail table).',
        'If Collections and Payments displays a results limit warning, narrow the date range or select a specific workstation or payment method.',
      ],
    },
    {
      id: 'ventas-vales-encargos',
      titulo: 'Voucher settlement and custom order tracking',
      resumen:
        'Tracking, reprinting, and batch-settling pending vouchers, plus tracking custom orders created in sales with envelope and shipping labels.',
      rutas: ['/ventas/vales', '/ventas/encargos'],
      etiquetas: [
        'vouchers',
        'voucher settlement',
        'gift voucher',
        'store credit',
        'loyalty',
        'pending balance',
        'custom orders',
        'envelope',
        'labels',
        'shipping',
        'deliver',
      ],
      pasos: [
        {
          titulo: 'Search and reprint pending vouchers',
          detalle:
            'In Voucher settlement, filter by From/To dates, Company, and Customer, then press Search. Only pending vouchers (gift, store credit, and loyalty) are listed. Press Print on a row or select multiple vouchers and use Print selected to reprint them on the workstation\'s receipt printer with their current pending balance.',
        },
        {
          titulo: 'Settle vouchers in batch',
          detalle:
            'Check the boxes for the pending vouchers you want to mark as settled and press Settle selected. In the Settle vouchers window, enter the required Operator reason, check the Settlement date, and confirm.',
        },
        {
          titulo: 'Search custom orders and check their status',
          detalle:
            'In Custom order tracking, scan the envelope label or type delivery note, customer, or phone in Search, and filter with All, Pending, or Delivered. Each row shows the barcode, envelopes, customer, amount, On account, Pending, job type (Developing or Printing and Pickup or Courier), and status.',
        },
        {
          titulo: 'Open the delivery note, reprint labels, or deliver the order',
          detalle:
            'Use each custom order\'s action buttons: Delivery note opens the linked sale to collect payment or review; Labels lets you select and reprint envelope labels; Deliver marks the custom order as handed over to the customer after confirmation; and Shipping prints the shipping label when the mode is Courier and delivery is pending.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Deliver a custom order with a balance due',
          escenario:
            'A customer comes to pick up their photo developing envelope, which still has an unpaid balance.',
          resultado:
            'Scan the label in Custom order tracking, press Delivery note to finalize and collect the balance on the sale, then return to Custom order tracking and press Deliver to close it.',
        },
      ],
      consejos: [
        'Voucher settlement does not show internal till movements (I/S/P), only pending gift, store credit, and loyalty vouchers; already settled or expired vouchers cannot be selected.',
        'If you need to reprint a voucher, make sure the computer has a workstation configured with a receipt printer.',
        'Custom orders are always created from a sale containing items flagged with an envelope; if you scan a label from another store in Custom order tracking, the system will warn you that the envelope does not belong to this store.',
      ],
    },
    {
      id: 'ventas-abc-analisis',
      titulo: 'Sales ABC analysis by dimension',
      resumen:
        'Sales ABC analysis reports grouped by salespeople, items, families, customers, suppliers, hours, days of the week, weeks, and other dimensions.',
      rutas: ['/ventas/abc', '/ventas/abc/:dimension', '/listados/abc-ventas', '/listados/abc-ventas/:dimension'],
      etiquetas: [
        'abc',
        'sales abc',
        'sales analysis',
        'ranking',
        'margin',
        'salespeople',
        'items',
        'families',
        'customers',
        'hours',
        'weekly',
        'days of the week',
        'excel',
      ],
      pasos: [
        {
          titulo: 'Select the analysis dimension',
          detalle:
            'Open Sales ABC and choose the dimension you want to analyze: Days of the week, Weekly, Hours, Macrofamilies, Families, Subfamilies, Items, Groupings, Customers, Suppliers, Sections, Subsections, Profiles, or Salesperson. You can return to the selector at any time with ← Sales ABC.',
        },
        {
          titulo: 'Configure calculation and display options',
          detalle:
            'In the Options block, adjust Order, Currency, VAT, Value, Sale type, and the options specific to the chosen dimension (for example, Grouping and Format for items or customers, Interval and Chart by for hours, or Breakdown and Day of week for time-based reports).',
        },
        {
          titulo: 'Narrow the filter ranges',
          detalle:
            'Fill in the From/To ranges available for that dimension (sale or invoice dates, stores, items, families, customers, salespeople, workstations, sessions, price lists, or amounts) and generate the report.',
        },
        {
          titulo: 'Print or export to Excel',
          detalle:
            'Once the report has data, use Excel (CSV) to download it as a spreadsheet or Print to get the printable version.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Analyze the highest-margin items in a family over the last month',
          escenario:
            'You want to identify the most profitable items in a specific family during the past month.',
          resultado:
            'Go to Sales ABC → Items, select Order by margin, set the From/To dates and Family range, generate the report, and export it with Excel (CSV).',
        },
      ],
      consejos: [
        'Legacy /ventas/abc routes automatically redirect to the /listados/abc-ventas hub while preserving the chosen dimension.',
        'Each Sales ABC dimension has its own view permission; if you do not see an option, check your role permissions.',
      ],
    },
  ],
}
