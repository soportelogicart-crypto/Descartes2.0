import type { CapituloManual } from '../types'

export const capituloListadosAnalitica: CapituloManual = {
  id: 'listados-analitica',
  numero: '7',
  titulo: 'Reports, Analytics & Time Tracking',
  descripcion:
    'Report catalog, stock and ABC analysis, sales and customer listings, commissions, financials, Norma 43, depreciation schedules, and time tracking.',
  guias: [
    {
      id: 'listados-hub',
      titulo: 'Reports and listings catalog',
      resumen:
        'Central entry point to all Descartes 2.0 reports and quick shortcuts to operational screens in other modules.',
      rutas: ['/listados'],
      etiquetas: [
        'listings',
        'reports',
        'hub',
        'catalog',
        'search',
        'recent',
        'permissions',
        'shortcuts',
      ],
      pasos: [
        {
          titulo: 'Search for a report by name or keyword',
          detalle:
            'Type in the top search bar ("Search report: stock, abc, vat…") to filter cards in real time by title, description, or keywords, ignoring accents.',
        },
        {
          titulo: 'Use the Recent bar',
          detalle:
            'When the search box is empty, the Recent section appears at the top with the latest reports you opened so you can return to them in one click.',
        },
        {
          titulo: 'Browse by category and card type',
          detalle:
            'Cards are grouped into Masters, Sales, Purchases, Stock, and Tax & Collections. The Report tag indicates a query generated on screen; the Shortcut tag opens an operational screen in Sales, Purchases, Invoicing, or Maintenance.',
        },
        {
          titulo: 'Open a report or check permissions',
          detalle:
            'Click any card with the Open status to enter the report. If a card is dimmed with the No permission notice, your role does not have read permission enabled for that listing in Maintenance → Roles.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Quickly locate the inactive customers report',
          escenario:
            'You need a list of customers who have not purchased in months and cannot remember which category it is under.',
          resultado:
            'Type "inactive" in the catalog search bar; the Segmentation & Inactive card will appear ready for you to click Open.',
        },
      ],
      consejos: [
        'From any report you can return to the catalog using the "← Listings" link in the header.',
        'Reports are generated on screen first so you can verify the data before clicking Excel or Print.',
      ],
    },
    {
      id: 'listados-stock-inventario',
      titulo: 'Stock listing, low stock, and inventory analysis',
      resumen:
        'View valued stock by warehouse and grouping, detect items below minimum stock, and analyze products with no sales, excess coverage, or inventory anomalies.',
      rutas: ['/listados/stock', '/listados/stock-minimos', '/listados/stock-analisis'],
      etiquetas: [
        'stock',
        'inventory',
        'warehouse',
        'minimums',
        'replenishment',
        'no sales',
        'excess stock',
        'coverage',
        'anomalies',
      ],
      pasos: [
        {
          titulo: 'Choose the grouping in Stock Listing',
          detalle:
            'In /listados/stock select how to group stock: Macrofamilies, Subfamilies, Families, Items, Groupings, or Suppliers. From the form you can return to the selector with "← Stock listing".',
        },
        {
          titulo: 'Configure Options and Ranges in Stock Listing',
          detalle:
            'Adjust stock filtering options (Search type in Items or Stock in grouped views: ALL, STOCK ABOVE 0, STOCK BELOW 0, STOCK NOT EQUAL TO 0, STOCK EQUAL TO 0, or SALES BLOCKED), Item images, Price list/Price, Warehouses, and Format. In Ranges you can narrow down Year, Month, Warehouse, family, item, or supplier using the magnifying glass buttons; in Items you also have Last sale, Creation date, Last purchase, and Location.',
        },
        {
          titulo: 'Generate, export, or print stock levels',
          detalle:
            'Click Generate (or press Enter through the fields to the last one to run the query). When item detail is shown you will see Avg. Price, Stock, Units, Pack Units, Avg. Value, and Unit Value with group totals and WAREHOUSE TOTAL. You can then click Excel or Print.',
        },
        {
          titulo: 'Review Low Stock',
          detalle:
            'Open Low stock (/listados/stock-minimos), select a specific Warehouse or All, and click Generate. The table shows Stock, Minimum, Optimal, Missing units highlighted in red, and the supplier, with Excel and Preview / Print options.',
        },
        {
          titulo: 'Detect stagnant items, excess stock, or anomalies in Inventory Analysis',
          detalle:
            'In Inventory analysis (/listados/stock-analisis) choose the mode under Analysis: No sales (with stock), Excess stock (coverage), or Inventory anomalies. Set the Window (days), Max coverage if you chose excess, and optionally a Family with the magnifying glass; click Generate report to review stock, units sold, purchased, coverage, and reason, and export with Excel (CSV) or Print.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Find stocked items with no sales in the last 180 days',
          escenario:
            'You want to prepare a clearance sale for a specific family accumulating slow-moving inventory.',
          resultado:
            'In Inventory analysis select "No sales (with stock)", enter 180 in Window (days), pick the family with the magnifying glass, and click Generate report; you will get items with positive stock and no outflows in that period ready to export to Excel (CSV).',
        },
      ],
      consejos: [
        'In Stock listing, when you select or type a "From" value in a lookup range, the "To" field automatically copies the same code; change it if you need a broader range.',
        'Leaving Year and Month blank in Stock listing queries without restricting the stock record period.',
        'The listing keeps your filters and latest result in session while you switch tabs; if the row limit warning appears, narrow your ranges.',
      ],
    },
    {
      id: 'listados-abc-ventas-compras',
      titulo: 'Sales ABC and Purchases ABC',
      resumen:
        'ABC analysis of sales and purchases across multiple grouping dimensions, calculating amounts, costs, margins, percentage of total, and export to Excel or print.',
      rutas: ['/listados/abc-ventas', '/listados/abc-compras'],
      etiquetas: [
        'abc',
        'sales abc',
        'purchases abc',
        'margin',
        'profitability',
        'ranking',
        'hours',
        'weekly',
        'weekdays',
        'suppliers',
        'families',
      ],
      pasos: [
        {
          titulo: 'Select the dimension in Sales ABC',
          detalle:
            'In /listados/abc-ventas (also accessible from /ventas/abc) choose one of the 14 available dimensions: Days of the week, Weekly, Hours, Macrofamilies, Subfamilies, Families, Items, Groupings, Customers, Suppliers, Sections, Subsections, Profiles, or Salesperson.',
        },
        {
          titulo: 'Adjust Options and Ranges in Sales ABC',
          detalle:
            'Configure Sort order, Currency, VAT, Item images, Value, and Sale type. Depending on the dimension, additional controls appear such as Grouping, Format, Day of week, Breakdown, Interval, Chart by, or Management type (for example, Hourly sales matrix or bar chart by hours/days). In Ranges specify Date from/to and the dimension-specific filters using the lookup buttons.',
        },
        {
          titulo: 'Review and export the Sales ABC report',
          detalle:
            'Click Generate (leaving dates blank queries without a time limit). Review units, discounts, amount, cost, margin, %Margin, and %Of Total, and use Excel (CSV) or Print. To switch dimensions click "← Sales ABC".',
        },
        {
          titulo: 'Select the dimension in Purchases ABC',
          detalle:
            'In /listados/abc-compras choose among the 9 dimensions: Macrofamilies, Subfamilies, Families, Items, Groupings, Suppliers, Sections, Subsections, or Warehouses.',
        },
        {
          titulo: 'Filter and generate Purchases ABC',
          detalle:
            'In Options set Sort order, Currency, Item images, and where applicable Format, Value, and Stock-updated only. Fill in Date and available ranges (supplier, warehouse, family, item, batch, etc.), click Generate, and export with Excel (CSV) or Print.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Analyze which time slots generate the most sales',
          escenario:
            'You want to optimize store shifts by seeing which hours accounted for most of last month\'s revenue.',
          resultado:
            'Open Sales ABC → Hours, enter the month in Date from/to, select Chart by Amount, and click Generate; you will see the hourly breakdown with tickets, units, amount, margin, and the bar chart below the table.',
        },
      ],
      consejos: [
        'In Sales ABC, each dimension shows only the options and ranges that apply to it; switching dimensions clears previous ranges.',
        'Remember that permissions for each Sales ABC and Purchases ABC dimension can be granted or restricted individually in Maintenance → Roles.',
      ],
    },
    {
      id: 'listados-ventas-tickets-comparativa',
      titulo: 'Tickets report, sales detail, and period comparison',
      resumen:
        'View the counter tickets journal in different formats, review every sold line grouped by customer, and compare sales performance between two periods.',
      rutas: ['/listados/informe-tickets', '/listados/detalle-ventas', '/listados/comparativa-ventas'],
      etiquetas: [
        'tickets',
        'sales journal',
        'sales detail',
        'who bought',
        'delivery notes',
        'sales comparison',
        'trends',
        'periods',
        'variance',
      ],
      pasos: [
        {
          titulo: 'Generate the Tickets Report',
          detalle:
            'In /listados/informe-tickets select Currency and Format (Detailed, Summary, Super Summary, or Export). Narrow the Ranges (Store, POS terminal, Session, Date, Agent, Representative, Customer, Ticket, Origin, Salesperson) and click Generate to view the page-formatted preview; then use Excel (CSV) or Print.',
        },
        {
          titulo: 'Filter Sales Detail by customer and item',
          detalle:
            'In /listados/detalle-ventas enter From, To, Store, and Sales (All (delivery notes & tickets), Delivery notes only, or Tickets only). Expand More filters to set from/to ranges by Item or Customer (with lookup), Family, Subfamily, MacroFamily, Grouping, Terminal, Salesperson, Supplier, Section, Subsection, Activity, Postal code, Discount type, Invoice, or Batch.',
        },
        {
          titulo: 'Review customer subtotals in Sales Detail',
          detalle:
            'Click Generate to see each delivery note or ticket grouped by customer with Date, Document, Item, Description, Price, Units, Disc., Amount, Customer total, and Grand total. Export with Excel or print with Preview / Print.',
        },
        {
          titulo: 'Compare two date ranges in Sales Comparison',
          detalle:
            'In /listados/comparativa-ventas choose Group by (Family, Item, Customer, or Employee) and set Period A from/to and Period B from/to (by default it compares year-to-date against the same range last year).',
        },
        {
          titulo: 'Analyze amount and percentage variances',
          detalle:
            'Click Generate report to view the top summary bar with totals for both periods and the table with Amount A, Units A, Amount B, Units B, Difference, and Var. %. Use Excel (CSV) or Print to share the analysis.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Check which customers bought a specific item this year',
          escenario:
            'You need to notify every customer who bought a specific SKU to offer a spare part or upgrade.',
          resultado:
            'In Sales detail expand More filters, select the item in Item from and to using the lookup, and click Generate; you will see each customer with their documents, dates, and units purchased.',
        },
      ],
      consejos: [
        'In Tickets report, the Export format breaks down each ticket by VAT rate (Base, VAT, Surcharge, and Amount), which is useful for your accountant.',
        'In Sales detail and Tickets report, the start date cannot be later than the end date.',
      ],
    },
    {
      id: 'listados-clientes-crm',
      titulo: 'Customer report, statement, and segmentation & inactive customers',
      resumen:
        'Filter your customer base by commercial and loyalty data, review a customer\'s transaction statement and balance, and segment active or inactive buyers.',
      rutas: ['/listados/clientes', '/listados/extracto-clientes', '/listados/clientes-segmentacion'],
      etiquetas: [
        'customers',
        'customer report',
        'loyalty',
        'card',
        'points',
        'statement',
        'balance',
        'credit risk',
        'segmentation',
        'inactive',
        'crm',
      ],
      pasos: [
        {
          titulo: 'Search customers in the Customer Report',
          detalle:
            'In /listados/clientes use the free-text search (code, name, tax ID, phone, email, card…) and the dropdowns Loyalty (All, With loyalty, Without loyalty), Status (Active, Inactive, All), Store, and Sort by. Click Clear filters to reset all fields.',
        },
        {
          titulo: 'Apply advanced location, purchase, and loyalty criteria',
          detalle:
            'Open More filters to combine City, Province, Postal code, Country, Salesperson, Activity, Payment method, Customer type, creation or last purchase date ranges, No purchases since, Loyalty card no., Minimum points, Accepts marketing, With email, and With phone. Click Generate and then Excel or Preview / Print.',
        },
        {
          titulo: 'View the Customer Statement',
          detalle:
            'In /listados/extracto-clientes select the Customer (required, by code or lookup), enter From, To, and optionally Store, and click Generate. The header displays Opening balance, Period closing balance, and Accumulated risk.',
        },
        {
          titulo: 'Review Debit, Credit, and Running Balance',
          detalle:
            'The table lists invoices, uninvoiced delivery notes, and collections recorded on the delivery note payment date in chronological order, carrying the balance forward from the opening balance. Export with Excel or print with Preview / Print.',
        },
        {
          titulo: 'Segment your portfolio and find inactive customers',
          detalle:
            'In Customer segmentation & inactive (/listados/clientes-segmentacion) set Inactive days (90 by default), Min. purchases, Min. amount (€), an optional From/To range, a Family via lookup, and check Inactive only if you want to focus solely on customers without recent purchases. Click Generate report to see Segment, Purchases, Amount, Avg. ticket, Last purchase, Days without buying, and Contact.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Get a list of regular inactive customers for a reactivation campaign',
          escenario:
            'You want to reach out to customers who have made at least 3 purchases but have not returned in over 120 days.',
          resultado:
            'In Customer segmentation & inactive enter 120 in Inactive days, 3 in Min. purchases, check Inactive only, and click Generate report; export the table to Excel (CSV) with phone and email for the campaign.',
        },
      ],
      consejos: [
        'In Customer report, "With loyalty" filters customers who have an assigned loyalty card number.',
        'Customer statement excludes receipt settlements without a date in the database; always check Accumulated risk for the current balance.',
      ],
    },
    {
      id: 'listados-comisiones-pedidos-pendientes',
      titulo: 'Order & delivery note commissions and pending orders',
      resumen:
        'Calculate supplier and employee commissions on orders or fulfilled delivery notes, and track orders with goods still pending delivery.',
      rutas: [
        '/listados/comisiones-proveedor',
        '/listados/comisiones-trabajadores',
        '/listados/comisiones-albaranes',
        '/listados/pedidos-pendientes-entrega',
      ],
      etiquetas: [
        'commissions',
        'agents',
        'supplier',
        'employees',
        'delivery notes',
        'settlement',
        'pending orders',
        'partial delivery',
        'no delivery note',
      ],
      pasos: [
        {
          titulo: 'Check Supplier or Employee Commissions on orders',
          detalle:
            'Open /listados/comisiones-proveedor or /listados/comisiones-trabajadores, select From, To, and Store, and expand More filters if you need to narrow by Order, Customer, or Supplier/Employee range. Click Generate to view the order amount and calculated commission.',
        },
        {
          titulo: 'Understand how both order commission listings differ',
          detalle:
            'Supplier commissions shows one line per order with the fixed commission saved on the order. Employee commissions shows one line per employee commission (if an order has two commission agents, it appears twice) indicating the % and commission on the order total.',
        },
        {
          titulo: 'Settle commissions from Delivery Note Commissions',
          detalle:
            'In /listados/comisiones-albaranes filter by From, To, Issuing company, and under More filters by Customer, Supplier, or Employee. Clicking Generate displays two separate blocks—Supplier commissions and Agent commissions (Agent 1 and Agent 2)—with the Condition (Fixed amount or %) and a final summary table to settle both without mixing them.',
        },
        {
          titulo: 'Track Pending Delivery Orders',
          detalle:
            'In /listados/pedidos-pendientes-entrega filter by From, To, Creating company, Status (All pending, Partially delivered, or No delivery note), and Customer reference. Under More filters you can narrow by Expected date, Customer, and Order, then click Generate.',
        },
        {
          titulo: 'Open the product-level detail of a pending order',
          detalle:
            'In the pending orders table click the Detail button on any row to see all its lines below with Product, Description, Zone, Ordered, Delivered, Pending quantity, and Pending amount. From that panel you can click Print detail or Close.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Prepare monthly commission settlement for agents based on delivered goods',
          escenario:
            'At month-end you need to pay commissions on delivered notes without double-counting orders shipped in multiple deliveries.',
          resultado:
            'In Delivery note commissions select the month in From and To and click Generate; each delivery note is counted once, split into supplier and agent blocks, ready to export to Excel or print.',
        },
      ],
      consejos: [
        'All of these reports share the top toolbar with Generate, Excel, and Preview / Print.',
        'In Pending delivery orders, the calculation accounts for all delivery notes linked to the order to determine the exact remaining quantity.',
      ],
    },
    {
      id: 'listados-fiscal-iva-cobros-contable',
      titulo: 'VAT report, collections by payment method, and accounting comparison',
      resumen:
        'Get the tax breakdown of VAT bases and amounts by document, review collections grouped by payment method, and compare accounting balances between two fiscal years or periods.',
      rutas: [
        '/listados/informe-iva',
        '/listados/cobros-pagos-forma-pago',
        '/listados/comparativa-contable',
      ],
      etiquetas: [
        'vat',
        'vat report',
        'tax bases',
        'tax amounts',
        'pdf',
        'lrod',
        'collections',
        'payment method',
        'accounting comparison',
        'accounts',
        'balances',
      ],
      pasos: [
        {
          titulo: 'Configure the VAT Report',
          detalle:
            'In /listados/informe-iva select Status under Options (All, Posted, Unposted, -, +, Not sent LROD) and Format (Normal, Extended, Customer, or Extended acct.). In Ranges enter Date from/to and, if needed, Store, Customer (lookup), Origin, Session close, Terminal (lookup), Session, or Invoice no.',
        },
        {
          titulo: 'Generate, preview as PDF, and review the VAT rate summary',
          detalle:
            'Click Generate to load the table with dynamic Base and Tax columns for each VAT rate present in the period and the bottom Summary by VAT % block. You can click Preview to open the PDF in a pop-up window, Excel to download CSV, or Print.',
        },
        {
          titulo: 'Check Collections & Payments by Payment Method',
          detalle:
            'In /listados/cobros-pagos-forma-pago enter From, To, and optionally a Payment method (code or lookup) and click Generate report. You will see a top bar with the period total and subtotal per payment method, followed by the document list, exportable via Excel (CSV) or Print.',
        },
        {
          titulo: 'Compare balances across periods in Accounting Comparison',
          detalle:
            'In /listados/comparativa-contable choose how to Group (Group (3 digits), Subgroup (4 digits), or Full account), optionally type a Prefix (e.g., 6, 7, or 430), select Period A from/to and Period B from/to, and click Generate report.',
        },
        {
          titulo: 'Review accounting variances and export',
          detalle:
            'Check Debit A, Credit A, Balance A, Balance B, Difference, and Var. % in the table alongside the top totals bar, and export the report with Excel (CSV) or Print.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Prepare the quarterly output VAT closing',
          escenario:
            'You need to provide your tax advisor with the breakdown of invoices and tickets for the quarter separated by VAT rate.',
          resultado:
            'In VAT report enter the quarter dates, click Generate to verify the Summary by VAT %, and click Preview to get the PDF or Excel to send the CSV file.',
        },
      ],
      consejos: [
        'To use the Preview button in VAT report, make sure pop-up windows are allowed in your browser.',
        'In VAT report, entering a Customer "From" automatically fills the "To" field with the same code.',
      ],
    },
    {
      id: 'listados-cuadro-mando-norma43-amortizaciones',
      titulo: 'Financial dashboard, Norma 43 reconciliation, and depreciation',
      resumen:
        'Monitor key business financial KPIs, match bank statements in CSB43 / Norma 43 format against invoices, and calculate straight-line depreciation schedules with suggested journal entries.',
      rutas: [
        '/listados/cuadro-mando-financiero',
        '/listados/conciliacion-norma43',
        '/listados/amortizaciones',
      ],
      etiquetas: [
        'dashboard',
        'financial',
        'kpi',
        'margin',
        'top customers',
        'norma 43',
        'csb43',
        'bank reconciliation',
        'statement',
        'depreciation',
        'accruals',
      ],
      pasos: [
        {
          titulo: 'View the Financial Dashboard',
          detalle:
            'Opening /listados/cuadro-mando-financiero automatically loads the period from the start of the year to today. Change the From and To dates and click Generate report to refresh the KPI bar (Invoiced, Purchases, Est. margin, and Avg. ticket), Monthly trend table, Payment method breakdown, and Top 10 customers.',
        },
        {
          titulo: 'Export the dashboard monthly trend',
          detalle:
            'Use Excel (CSV) to download the monthly trend table (Month, Invoiced, Purchases, and Estimated margin) or click Print to get a paper report with the KPIs in the header.',
        },
        {
          titulo: 'Import a bank statement in Bank Reconciliation (Norma 43)',
          detalle:
            'In /listados/conciliacion-norma43 select your bank file under CSB43 / Norma 43 file (.n43, .txt, .csb, or .43) or click Load sample to test the format. Adjust Day tolerance (±) between 0 and 60 days (5 by default) and click Reconcile.',
        },
        {
          titulo: 'Review matched and pending transactions',
          detalle:
            'The screen shows account details, a summary of Transactions, Reconciled, Pending, Credits, and Debits, and the table with each entry\'s status and matching Invoice found. You can export the result with Excel (CSV) or Print.',
        },
        {
          titulo: 'Calculate schedules in Depreciation & Accruals',
          detalle:
            'In /listados/amortizaciones fill in Asset parameters: Description, Start date, Acquisition cost (€), Residual value (€), Useful life (years), Frequency (Annual or Monthly), Expense account, and Accumulated account. Click Calculate schedule to obtain the Depreciable base, Annual rate, and each installment with its Accumulated amount, Net book value, and Suggested entry; export with Excel (CSV) or Print.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Reconcile the week\'s bank credits with issued invoices',
          escenario:
            'You download the .n43 file from your bank containing incoming customer transfers.',
          resultado:
            'In Bank reconciliation (Norma 43) upload the file, keep the 5-day tolerance, and click Reconcile; credits matching invoices are marked Reconciled with the linked invoice number and customer.',
        },
      ],
      consejos: [
        'If the Norma 43 file contains no transaction records (type 22), the table will warn you that no transactions were found.',
        'In Depreciation & accruals, the displayed journal entries are an indicative proposal using the accounts you enter in the form; review them before posting.',
      ],
    },
    {
      id: 'listados-control-horario',
      titulo: 'Time tracking and attendance log',
      resumen:
        'Record employees\' daily clock-ins and clock-outs with optional remarks, and query, print, or export hours worked over a period.',
      rutas: ['/listados/control-horario'],
      etiquetas: [
        'time tracking',
        'clock in',
        'clock out',
        'attendance',
        'shift',
        'employees',
        'hours worked',
      ],
      pasos: [
        {
          titulo: 'Select the employee to clock in or out',
          detalle:
            'The top bar of /listados/control-horario preloads the terminal\'s salesperson code if configured. You can also type another code in Employee or pick one with the lookup button; the badge indicates whether they are Off shift or On shift since their clock-in time.',
        },
        {
          titulo: 'Record a clock-in or clock-out',
          detalle:
            'Optionally add a comment in Remarks (up to 50 characters, e.g., "morning shift") and click Clock in if the employee is off shift, or Clock out if they already have an open shift. The system confirms the entry and updates the status.',
        },
        {
          titulo: 'Query the attendance log',
          detalle:
            'In the left panel Shift query set the From and To range (defaults to the 1st of the month through today), leave Employee blank to view everyone or look up a specific employee, and click Generate report.',
        },
        {
          titulo: 'Review totals and export the timesheet',
          detalle:
            'Check the number of shifts, Total time worked, and each row with Clock-in, Clock-out (or "In progress" if they have not clocked out yet), Duration, In remarks, and Out remarks. Use Excel (CSV) or Print to archive or hand over the log.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Generate an employee\'s monthly timesheet',
          escenario:
            'At month-end you need to print the clock-in, clock-out, and total hours worked record for a salesperson.',
          resultado:
            'In Shift query select the month in From and To, look up the employee, click Generate report, and then Print to obtain the Time Tracking Log with total hours at the bottom.',
        },
      ],
      consejos: [
        'If a query is already displayed on screen when you click Clock in or Clock out, the listing refreshes automatically with the new entry.',
        'Check that no shifts remain "In progress" at the end of the day so duration and total hours calculations remain accurate.',
      ],
    },
  ],
}
