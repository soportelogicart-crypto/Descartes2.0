import type { CapituloManual } from '../types'

export const capituloComprasInventario: CapituloManual = {
  id: 'compras-inventario',
  numero: '5',
  titulo: 'Purchases, Inventory, and Labels',
  descripcion:
    'Management of purchase delivery notes, receiving pending stock, supplier orders, invoice lookup, inventory counts, and the label printing queue.',
  guias: [
    {
      id: 'compras-albaranes-listado',
      titulo: 'Purchase delivery notes: search and lookup',
      resumen:
        'How to locate purchase delivery notes in the main list, filter by supplier or number, and tell their stock or accounting status.',
      rutas: ['/compras', '/compras/albaranes'],
      etiquetas: [
        'purchases',
        'delivery notes',
        'purchase delivery note',
        'goods receipt',
        'merchandise',
        'supplier',
        'supplier delivery note',
        'flags',
        'return',
        'stock',
      ],
      pasos: [
        {
          titulo: 'Open the delivery notes list',
          detalle:
            'Opening Purchases takes you straight to Purchase delivery notes with your workstation\'s store preselected and the current year\'s date range applied.',
        },
        {
          titulo: 'Apply filters in the Search panel',
          detalle:
            'In the left panel you can filter by Store, From and To dates, Supplier (typing a code or name, or clicking the magnifying glass to open Search supplier), Warehouse, Delivery note, and Their delivery note, then click Search.',
        },
        {
          titulo: 'Filter and sort from the table columns',
          detalle:
            'Type in the box beneath each header to narrow results and click a column title to sort. The Delivery note, Their del. note, and Supplier columns query the entire database; the rest filter the rows already loaded. Click Clear filters to reset them.',
        },
        {
          titulo: 'Read the Flags column and open a record',
          detalle:
            'The Flags column shows document indicators: Dev (return or credit delivery note), Stock (inventory already updated), and Ctb (posted to accounting). Click the delivery note number or double-click the row to open its record, or click New delivery note to register a receipt.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Find a delivery note by supplier reference',
          escenario:
            'A supplier asks about document ALB-2026-884 and you do not remember the exact receipt date.',
          resultado:
            'Clear or widen the dates if it belongs to another fiscal year, type 884 in Their delivery note or directly in the Their del. note column filter, and click the delivery note number to open the record.',
        },
      ],
      consejos: [
        'If the delivery note you are looking for is from another fiscal year, check the From and To fields because they default to January 1 through December 31 of the current year.',
        'Delivery notes marked with the Ctb flag are already posted to accounting and will open in read-only mode.',
      ],
    },
    {
      id: 'compras-albaran-ficha',
      titulo: 'Create, edit, and manage a purchase delivery note',
      resumen:
        'Guided creation of purchase delivery notes, importing lines from PDF or CSV, employee traceability, freight, stock updates, credits, and label generation.',
      rutas: ['/compras/albaranes/nuevo'],
      etiquetas: [
        'new delivery note',
        'purchase delivery note',
        'employee',
        'cashier',
        'import pdf',
        'csv',
        'freight',
        'margin',
        'retail price',
        'update stock',
        'recover',
        'credit',
        'return',
        'customer sale',
        'labels',
      ],
      pasos: [
        {
          titulo: 'Complete the three-step guided creation',
          detalle:
            'After clicking New delivery note, follow the steps in the top bar: 1. Store (confirm the store and click Continue), 2. Supplier (enter the code or click Search supplier / F4), and 3. Lines. The delivery note number is assigned when you click Save.',
        },
        {
          titulo: 'Fill in the header and responsible employee',
          detalle:
            'Complete Date, Their delivery note, Warehouse, Project, and Notes. In the Employee field, indicate who receives the merchandise (you can search with the magnifying glass) to preserve traceability. Under More purchase details you can enter Freight, Gross + freight, or Freight coeff., and review Amt. + freight, Retail total, and % Margin.',
        },
        {
          titulo: 'Enter lines manually or import a PDF / CSV',
          detalle:
            'Press F3 to jump to lines or use + Line. In Item, enter the code or EAN and press Enter (or F4 to search); if it does not exist, the app will offer to create it. Fill in Line warehouse, Lot, Qty., Price, and discounts (Disc1, Disc2, Disc3). You can also drag a digital PDF or CSV onto the Drop supplier delivery note here area to validate and load the lines.',
        },
        {
          titulo: 'Review cost and retail price alerts and save',
          detalle:
            'If the supplier differs from the item\'s default supplier or the cost changes relative to the reference, the system will ask whether you want to update the default supplier or adjust the retail price (PVP). When editing, each line is saved as you complete it and the Save button updates the header.',
        },
        {
          titulo: 'Update stock, recover, or perform follow-up actions',
          detalle:
            'Once the delivery note is saved, click Update to apply the receipts (or deductions if it is a return) to the warehouse stock for the month of the delivery note date. If you need to fix it later, use Recover to revert stock and unlock the document (as long as it is not in TrasCtb).',
        },
        {
          titulo: 'Print, credit, generate a sale, or send to labels',
          detalle:
            'From the top bar you can Print in A4, click Credit to create a return delivery note by selecting lines, or Delete if it is not yet updated or posted. Once the delivery note is updated you can also click Customer sale to generate a sale at list retail price, and from the lines section click Labels to queue its items and View queue to open Labels.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Receive a delivery note with freight and print its labels',
          escenario:
            'You receive a shipment of 15 items with a supplier PDF and 18.50 EUR in freight.',
          resultado:
            'After selecting store, supplier, and employee, you drag the PDF into the import area, review the loaded lines, enter 18.50 in Freight under More purchase details, save, and click Update to add the stock and Labels to send the items to the print queue.',
        },
      ],
      consejos: [
        'Before dragging a supplier PDF or CSV, you must select the supplier in the header; otherwise the import area will not be available.',
        'Saving a purchase delivery note does not update stock automatically: you must click Update in the record or process it from Pending stock.',
        'If you enable freight in the header, the system will warn you that the freight cost will be prorated into the CT Price of all lines upon saving.',
      ],
    },
    {
      id: 'compras-pendientes-stock',
      titulo: 'Receiving delivery notes pending stock',
      resumen:
        'Dedicated inbox for recorded purchase delivery notes that have not yet added or deducted warehouse stock.',
      rutas: ['/compras/pendientes-stock'],
      etiquetas: [
        'pending stock',
        'stock pending',
        'update stock',
        'receiving',
        'pending receipts',
        'warehouse',
        'stock',
      ],
      pasos: [
        {
          titulo: 'Open the Pending stock update inbox',
          detalle:
            'Go to Pending stock under Purchases. This view shows only delivery notes whose stock has not been applied and leaves the From and To fields empty so older documents are not hidden.',
        },
        {
          titulo: 'Filter by store, warehouse, or supplier',
          detalle:
            'Use the Search panel or column filters to locate pending delivery notes for a specific store, warehouse, or supplier.',
        },
        {
          titulo: 'Review the record before applying stock if needed',
          detalle:
            'Click the delivery note number or double-click the row to open the record in review mode. If you need to adjust quantities, prices, or warehouse, click Edit, save your changes, and then apply stock.',
        },
        {
          titulo: 'Confirm the stock update',
          detalle:
            'Click the Update button in the Stock column of the list (or in the record\'s top bar) and confirm the prompt. Stock is applied to each line\'s warehouse in the month of the delivery note date, and the document leaves the pending inbox.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Validate received merchandise at the end of the day',
          escenario:
            'During the morning, three draft delivery notes were entered while boxes were being physically checked.',
          resultado:
            'You open Pending stock, open the delivery note that had a quantity discrepancy to correct it, and then click Update on all three documents to add the inventory to the warehouse.',
        },
      ],
      consejos: [
        'Once stock is updated, the delivery note is locked in UPDATED status; if you spot an error later, open it from Purchase delivery notes and click Recover.',
        'If a delivery note is marked as Ctb (posted to accounting), the Update button is disabled.',
      ],
    },
    {
      id: 'compras-pedidos-proveedor',
      titulo: 'Supplier orders and goods receipt',
      resumen:
        'How to create and look up supplier orders, track their status (pending, partial, or fulfilled), and generate purchase delivery notes when merchandise arrives.',
      rutas: ['/compras/pedidos', '/compras/pedidos/nuevo'],
      etiquetas: [
        'orders',
        'supplier order',
        'purchase orders',
        'receive order',
        'partial receipt',
        'pending',
        'partial',
        'fulfilled',
      ],
      pasos: [
        {
          titulo: 'Look up and filter supplier orders',
          detalle:
            'In Supplier orders, use the Search panel to filter by Store, From, To, Supplier, Warehouse, Order, and Status (Pending, Partial, or Fulfilled). In the table, the Order and Supplier columns search the entire database.',
        },
        {
          titulo: 'Create a new guided order',
          detalle:
            'Click New order and complete the three steps: 1. Store (Continue), 2. Supplier (Search supplier or F4), and 3. Lines. In the header you can specify Date, Max. receipt date, Warehouse, Salesperson, Notes, and, under More order details, Internal notes.',
        },
        {
          titulo: 'Add items and save the order',
          detalle:
            'When moving to lines, the header collapses to give you more space (you can reopen it with Header or Hide header). Enter each item with code + Enter or F4, Ordered quantity, Price, and % Disc., then click Save to assign the order number. You can also use Print to output the document in A4.',
        },
        {
          titulo: 'Receive merchandise and generate the purchase delivery note',
          detalle:
            'On a Pending or Partial order (outside edit mode), click Receive to open Generate purchase delivery note. Enter Delivery note date, Their delivery note, and Warehouse, adjust the To receive column (or use All pending / Clear), and click Create delivery note.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Partial receipt of an order',
          escenario:
            'You ordered 20 units of an item and the supplier delivers only 12 today.',
          resultado:
            'Click Receive on the order, enter 12 in To receive, and click Create delivery note. A purchase delivery note is generated for those 12 units and the order moves to Partial status with 8 units remaining for a future receipt.',
        },
      ],
      consejos: [
        'The Fulfilled quantity is updated only through the Receive button; it cannot be edited manually in the lines.',
        'Lines that already have a fulfilled quantity greater than zero cannot be deleted or changed to another item, and once the order becomes Fulfilled it switches to read-only mode.',
        'Remember that the purchase delivery note created when receiving an order must have its stock updated to increase warehouse inventory.',
      ],
    },
    {
      id: 'compras-facturas-proveedor',
      titulo: 'Supplier invoices (lookup)',
      resumen:
        'How to search recorded supplier invoices and review their header, tax base and VAT breakdown, and due-date schedule.',
      rutas: ['/compras/facturas'],
      etiquetas: [
        'purchase invoices',
        'supplier invoices',
        'tax bases',
        'vat',
        'surcharge',
        'due dates',
        'their invoice',
        'supplier payments',
      ],
      pasos: [
        {
          titulo: 'Filter the supplier invoices list',
          detalle:
            'In Supplier invoices, set the From and To date range (it defaults to today\'s date) and, if needed, filter by Supplier (with the magnifying glass), Invoice, Their invoice, or Status. Click Search to run the query.',
        },
        {
          titulo: 'Review the list summary',
          detalle:
            'The table shows Date, Invoice, Their invoice, Supplier, Status, Payment method, and the Base total. Use the bottom pagination if there are multiple pages of results.',
        },
        {
          titulo: 'Open an invoice\'s details',
          detalle:
            'Click the invoice number or double-click the row to open its record in read-only mode. You will see three sections: Header (numbers, date, status, supplier, and payment method), Bases and VAT (Taxable base, % VAT, % Surcharge, and VAT amount), and Due dates (date, amount, and status for up to six installments). Click List to go back.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Check the due dates of a received invoice',
          escenario:
            'You need to confirm on which dates and for what amounts payments are due for supplier invoice 1045.',
          resultado:
            'Widen the date range in Supplier invoices, search for 1045 in the Invoice field, open the record, and review the Due dates table with each date, amount, and status.',
        },
      ],
      consejos: [
        'This screen is read-only (lookup): it lets you verify tax bases, VAT amounts, and due dates, but not create or modify supplier invoices.',
        'When opening the list, From and To default to the current day; widen the date range if invoices from earlier days do not appear.',
      ],
    },
    {
      id: 'inventario-recuento',
      titulo: 'Inventory count and stock reconciliation',
      resumen:
        'How to freeze a warehouse\'s stock, count units manually, on paper, or via photo/PDF reading, review variances in preview, and reconcile inventory.',
      rutas: ['/inventario'],
      etiquetas: [
        'inventory',
        'count',
        'stock',
        'reconcile',
        'freeze stock',
        'count sheet',
        'ocr',
        'photo',
        'pdf',
        'variances',
        'warehouse',
      ],
      pasos: [
        {
          titulo: 'Select warehouse and freeze filters',
          detalle:
            'In Inventory count, choose the Warehouse for the active store. Under Options, configure Exclude discontinued (Yes or No) and Reservations (Do not add or Add as inventoried). If you only want to count part of the catalog, narrow the Ranges (Family, Subfamily, Group, Item, or Supplier) using the From and To fields and their magnifying glass.',
        },
        {
          titulo: 'Freeze the warehouse stock',
          detalle:
            'Click Freeze stock and confirm the prompt. The system takes a snapshot of the current stock for the items matching your filter to start the count.',
        },
        {
          titulo: 'Record quantities manually or print the count sheet',
          detalle:
            'To count directly on screen or with a scanner, enter Item / EAN and Quantity and click Add. If you prefer to count on paper, click Count sheet, choose whether to Show theoretical stock and how to sort within each family (Code or Description), and click Print sheet.',
        },
        {
          titulo: 'Upload a handwritten sheet via photo or PDF',
          detalle:
            'Click Read sheet (photo / PDF) to open the reading wizard. Use Select photos or PDF or Take photo with camera (up to 20 pages), click Interpret, and review the detected rows (uncertain ones are flagged). Choose whether to Set counted quantity or Add to already counted, then apply the batch to the count.',
        },
        {
          titulo: 'Correct lines and review the Preview',
          detalle:
            'Check Only with variance to focus on discrepancies or use the Correct button on a row (Save, Uncounted, or Cancel). Before closing, click Preview to calculate changes against current real stock (Frozen, Real stock, Counted, Variance, and Amount at average cost); from there you can Print report or Export CSV.',
        },
        {
          titulo: 'Reconcile stock or discard the count',
          detalle:
            'Click Update stock: the system will recalculate the current preview and ask for confirmation showing how many items change and how many uncounted items will be set to zero. Confirming reconciles stock and closes the count. To cancel without changing stock, click Discard.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Partial inventory of one family using a paper sheet and photo',
          escenario:
            'You want to reconcile only family 04 in the main warehouse without interrupting work in other sections.',
          resultado:
            'Enter 04 in Family From and To, click Freeze stock, print the blind Count sheet, upload a photo of the completed sheet with Read sheet (photo / PDF), review the Preview, and confirm Update stock.',
        },
      ],
      consejos: [
        'Any frozen item left uncounted will be set to zero stock when you click Update stock.',
        'If you already have an active count in that warehouse and click Freeze stock again, the previous count is replaced and any quantities already entered are lost.',
        'Any change to the count invalidates the previous Preview; check it again right before confirming Update stock.',
      ],
    },
    {
      id: 'etiquetas-cola',
      titulo: 'Label printing queue',
      resumen:
        'How to add items to the label queue, adjust copy counts, preview the workstation\'s format, and launch batch printing.',
      rutas: ['/etiquetas'],
      etiquetas: [
        'labels',
        'label queue',
        'barcode',
        'ean',
        'print labels',
        'template',
        'format',
        'copies',
        'workstation',
      ],
      pasos: [
        {
          titulo: 'Check the workstation and store filter',
          detalle:
            'The label queue is shared in the database and each line records the workstation that generated it (for example, from a purchase delivery note). By default, Workstation only and Store only are checked so you see only your own labels; uncheck them if you need to see labels from other workstations.',
        },
        {
          titulo: 'Add items manually or with a scanner',
          detalle:
            'In the top bar, enter the code, alternate code, or EAN in Item / EAN (the field automatically regains focus for scanning and has a magnifying glass for Search item), set the number of Copies, and click Add or press Enter.',
        },
        {
          titulo: 'Adjust copies and clean up the queue',
          detalle:
            'You can change the Quantity of copies directly in each table row. Use the selection checkboxes to work with multiple lines, Remove to delete a single row, or Remove selection and Remove page to clear in bulk.',
        },
        {
          titulo: 'Choose a format, preview, and print',
          detalle:
            'Select the Format (label template available for your workstation) and verify the displayed Printer. Click Preview on a row or Preview in the toolbar to inspect the actual layout, then use Print selection or Print all (page) to confirm and send the batch to the printer.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Label newly received merchandise from purchases',
          escenario:
            'You just clicked Labels inside a purchase delivery note and want to print only a few items with 2 copies each.',
          resultado:
            'Open Label queue (or click View queue from the delivery note), set the Quantity column to 2 on the desired rows, check their boxes, choose the shelf Format, and click Print selection.',
        },
      ],
      consejos: [
        'If this computer does not have a workstation configured, the Workstation only filter will show a warning and you will not be able to print until a workstation is configured.',
        'You can automatically send all lines of a purchase delivery note to this queue using the Labels button inside the delivery note record.',
      ],
    },
  ],
}
