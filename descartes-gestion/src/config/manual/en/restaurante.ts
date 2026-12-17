import type { CapituloManual } from '../types'

export const capituloRestaurante: CapituloManual = {
  id: 'restaurante',
  numero: '4',
  titulo: 'Restaurant',
  descripcion: 'Enabling the module per store, dining room and table map, kitchen orders, splitting bills, and kitchen display screens.',
  guias: [
    {
      id: 'restaurante-activacion-y-mapa',
      titulo: 'Module activation and table map',
      resumen: 'How to enable restaurant features for each store, choose the visual theme, and open tables from the floor plan.',
      rutas: ['/restaurante'],
      etiquetas: [
        'restaurant',
        'enable restaurant',
        'table map',
        'floor plan',
        'rooms',
        'dining room',
        'open table',
        'guests',
        'skin',
        'stores',
      ],
      pasos: [
        {
          titulo: 'Enable the module in the store profile',
          detalle:
            'Go to Maintenance → Stores, open the store that operates with a dining room, and check «Restaurant (tables, kitchens, and dining room orders)». If you want to assign each dish to a guest while taking orders, also check «Restaurant: prompt for guest on each product».',
        },
        {
          titulo: 'Choose the visual theme (skin) for the store',
          detalle:
            'In the same store profile, you can select the «POS and dining rooms appearance (skin)» field (for example, Classic or Bodegas Loxarel) to adapt the colors of the floor plan, tables, and top POS bar.',
        },
        {
          titulo: 'Switch rooms and check the floor plan status',
          detalle:
            'When you enter Restaurant, you will see tabs for each room in the header showing the number of open tables. Click a tab to switch rooms or click «Refresh» to update the floor plan manually (it also refreshes automatically every 20 seconds).',
        },
        {
          titulo: 'Open a free table or enter an occupied one',
          detalle:
            'Click a free table to open the «How many guests?» dialog and select the number of people; the bill is created with the room\'s price list and opens immediately. If the table is already occupied, clicking it takes you directly to its bill.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Open a terrace table for 4 guests',
          escenario: 'Four customers arrive at the Terrace room and table 6 is shown as free on the floor plan.',
          resultado: 'Click the Terrace tab, tap table 6, and select 4 in «How many guests?». The table switches to occupied with the Terrace price list and the order screen opens.',
        },
      ],
      consejos: [
        'The Restaurant section in the side menu only appears when the active store has the restaurant checkbox enabled. If you see a notice stating that restaurant features are not enabled for this store, check the store profile and reload the context.',
        'If a table shows the «In use» badge, another workstation is currently editing its bill; when you enter, you can see who has it open and take control if that terminal has frozen.',
        'If you are working offline, the floor plan displays a notice with the time of the last saved copy; bills opened on other workstations may not be up to date.',
      ],
    },
    {
      id: 'restaurante-cuenta-y-comandas',
      titulo: 'Table bill and kitchen orders',
      resumen: 'How to take orders from the touch menu, add courses and kitchen notes, send orders, and manage locks between terminals.',
      rutas: ['/restaurante/mesa', '/restaurante/mesa/:mesa'],
      etiquetas: [
        'table bill',
        'order',
        'menu',
        'to kitchen',
        'course',
        'note',
        'kitchen message',
        'free table',
        'cancel all',
        'take control',
      ],
      pasos: [
        {
          titulo: 'Add products from the menu or search',
          detalle:
            'Use the «Menu» tab (or the left panel on large screens) to tap items on the touch keypad and navigate between levels with «← Back». You can also adjust «Qty.», enter a «Code, EAN, or name» and click «Add», or open the search dialog with «Search».',
        },
        {
          titulo: 'Separate by courses and assign a guest',
          detalle:
            'Click «Course» to insert separators on the ticket (such as STARTERS, MAINS, or DESSERTS). If the store has per-guest ordering enabled, tap a chair at the table or the «C1», «C2»… buttons before tapping products to assign them to that person.',
        },
        {
          titulo: 'Edit lines and add kitchen notes',
          detalle:
            'In the «Bill» list, you can add or subtract units with «+» and «−» or remove a line with «×». Tap a line to open its edit bar with «Price», «Discount», «Guest C…», and «Note» (to add instructions like «no onion» or «rare» before sending it to the kitchen).',
        },
        {
          titulo: 'Send the order or a message to the kitchen',
          detalle:
            'Click «To kitchen» to send pending lines to the configured kitchen printers and displays; sent lines are marked with «✓ Already in kitchen». If you need to send a general notice for the table (for example, «fire mains»), click «Message».',
        },
        {
          titulo: 'Save and go back, free the table, or cancel all',
          detalle:
            'Click «Save» or «← Map» to save changes and return to the floor plan. If the table was opened by mistake with no items, use «Free table». To clear the entire bill, click «Cancel all» and confirm with «Yes, cancel all»; if dishes were already sent to the kitchen, the cancellation will also be sent.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Take an order with starters and a note on a dish',
          escenario: 'Table 3 orders two starters to share and a rare entrecote.',
          resultado: 'Click «Course» and choose STARTERS, add the starters, tap the entrecote line, click «Note», and select «rare». When you click «To kitchen», the order arrives grouped by courses with the note under the dish.',
        },
      ],
      consejos: [
        'Once a line has the «✓ Already in kitchen» mark, the «Note» button is disabled; to notify the kitchen of a later change, use the «Message» button.',
        'If another terminal has the same table open, the «Bill in use» notice will appear. Use «Take control» only if the other workstation has frozen, as it will lose any unsaved changes.',
      ],
    },
    {
      id: 'restaurante-dividir-y-cobrar',
      titulo: 'Splitting bills and charging per guest',
      resumen: 'How to split items among guests, collect partial or full payments, and issue a receipt or invoice.',
      rutas: ['/restaurante/mesa', '/restaurante/mesa/:mesa'],
      etiquetas: [
        'split bill',
        'charge',
        'guest',
        'partial payment',
        'customer',
        'receipt',
        'invoice',
        'print',
        'email',
      ],
      pasos: [
        {
          titulo: 'Link a customer if an invoice is needed',
          detalle:
            'At the top of the bill, click «Customer» (or «Change» if one is already selected) to search for an existing customer, or click «New» to create one without leaving the table. If you do not select a customer, an anonymous receipt will be issued.',
        },
        {
          titulo: 'Enable Split bill mode',
          detalle:
            'Click «Split bill» in the bill footer to open the per-guest split panel (C1, C2…). To return to the normal view without charging, click «Exit split» or «Hide split».',
        },
        {
          titulo: 'Assign products and split quantities',
          detalle:
            'Check the lines that belong to a person and click «Assign to C1», «Assign to C2»… If a checked line has more than one unit, the system will ask how many units go to that guest and leave the rest on the original line.',
        },
        {
          titulo: 'Charge per guest or charge the full table',
          detalle:
            'In split mode, click «Charge C1», «Charge C2»… to collect each share with its own receipt or invoice. To charge the entire bill at once, click «Charge» in the footer.',
        },
        {
          titulo: 'Print, email, and continue',
          detalle:
            'After confirming payment, you will see the «Print» and «Send by email» buttons. If it was a partial payment for one guest, click «Continue with bill» to keep working on the rest of the table; if the bill is closed, click «Back to map».',
        },
      ],
      ejemplos: [
        {
          titulo: 'Split a shared bottle and charge a guest leaving early',
          escenario: 'At a table of 3 people, there are 3 coffees on the same line and guest C1 wants to pay only for their coffee and dish.',
          resultado: 'Click «Split bill», check the dish and the 3-coffee line, click «Assign to C1», and enter 1 unit of coffee. Then click «Charge C1», hand over their receipt, and click «Continue with bill» to keep the table open for C2 and C3.',
        },
      ],
      consejos: [
        'Check each guest\'s summary (amount and number of items) before clicking «Charge C…» to verify that no item is left unassigned.',
      ],
    },
    {
      id: 'restaurante-configuracion',
      titulo: 'Configuring rooms, tables, kitchens, and printers',
      resumen: 'How to design the room and table floor plan, create kitchens, assign items to each kitchen, and configure printers and quick texts.',
      rutas: ['/restaurante/configuracion'],
      etiquetas: [
        'rooms and tables',
        'restaurant settings',
        'floor plan',
        'decorations',
        'kitchens',
        'items per kitchen',
        'kitchen printers',
        'courses',
        'messages',
        'quick notes',
      ],
      pasos: [
        {
          titulo: 'Create and manage rooms',
          detalle:
            'In the «Rooms» section, enter the name of the new room, choose its «Price list» (1 to 9), and click «Add room». You can rename a room, change its price list, or click «Delete» on any existing room.',
        },
        {
          titulo: 'Design the table and decoration floor plan',
          detalle:
            'Select a room to view its floor plan. Click «New table» (or «Edit» in the table list) to set the number, name, seats, and shape (Square, Round, or Rectangular) and click «Save table». Drag tables to position them on the 10-unit grid, drag their corner to resize them, or use «Rotate 90°». You can also add decorations (plant, wall, bar, door, window, column), rotate them with «Rotate», or remove them with «Remove decoration».',
        },
        {
          titulo: 'Configure kitchens and screen shortcuts',
          detalle:
            'In «Kitchens», click «New kitchen» (or «Edit») to set «Description», «Printer», «Printer 2 (optional)», «Line feeds», and «Paper cut per dish», and click «Save kitchen». Right below, in «Kitchen screens», you have direct links to open each kitchen display.',
        },
        {
          titulo: 'Assign items to each kitchen',
          detalle:
            'In «Items per kitchen», search by code or description and filter by family, subfamily, or kitchen. Choose the main «Kitchen» and, if applicable, «Kitchen 2» for each item and click «Save». Items without a kitchen are not sent to kitchen orders.',
        },
        {
          titulo: 'Set workstation printers and quick texts',
          detalle:
            'In «Kitchen printers for this workstation», specify which thermal printer this computer uses for each kitchen (if left blank, the kitchen\'s default printer is used) and click «Save». At the bottom of the page, you can add or remove «Ticket courses», «Table messages for kitchen», and «Quick notes for products».',
        },
      ],
      ejemplos: [
        {
          titulo: 'Separate drinks for the bar and hot dishes for the kitchen',
          escenario: 'The venue has one printer at the bar and another in the kitchen and wants each order to print in its own area.',
          resultado: 'Create the Bar and Kitchen kitchens in the «Kitchens» section, assign each drink to Bar and each dish to Kitchen in «Items per kitchen», and configure the printers in «Kitchen printers for this workstation».',
        },
      ],
      consejos: [
        'Kitchens are shared across all stores, while rooms, tables, and workstation printers apply to the active store and computer.',
        'Tables cannot overlap each other on the floor plan, but decorations can be placed next to them.',
        'If «Items per kitchen» exceeds 1,000 results, use the search bar or column filters to locate products before saving.',
      ],
    },
    {
      id: 'restaurante-pantalla-cocina',
      titulo: 'Kitchen screens and preparation workflow',
      resumen: 'How to view open orders on the kitchen or bar display and advance their status until they are served.',
      rutas: ['/restaurante/cocina', '/restaurante/cocina/:cocina'],
      etiquetas: [
        'kitchen screen',
        'kitchen',
        'bar',
        'kds',
        'orders',
        'pending',
        'preparing',
        'ready',
        'served',
        'cancellation',
      ],
      pasos: [
        {
          titulo: 'Open the corresponding kitchen screen',
          detalle:
            'From Restaurant → Rooms and tables, go to the «Kitchen screens» block and click the button for the kitchen or bar you want to display on that monitor.',
        },
        {
          titulo: 'Read the order cards',
          detalle:
            'Each card shows the source table (or «No table»), time, bill number, workstation, and current status. On the lines you will see the guest («C1», «C2»…), quantity, product, courses, and notes marked with «»».',
        },
        {
          titulo: 'Identify cancellations and dining room messages',
          detalle:
            'Cancelled orders stand out with the notice «CANCEL · do not prepare these units». General messages sent from the dining room appear with the prefix «MESSAGE:».',
        },
        {
          titulo: 'Advance the preparation status',
          detalle:
            'Click the main button on each card to move it through the workflow: from «Pending» click «Start» (changes to «Preparing»), then click «Ready», and when it goes out to the dining room click «Served» to remove it from open orders.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Complete an order in the kitchen',
          escenario: 'An order arrives from Table 4 with two dishes and the note «no onion».',
          resultado: 'When starting to cook, the chef clicks «Start» («Preparing» status); when plating, they click «Ready»; and when the waiter picks it up, they click «Served», removing it from the screen.',
        },
      ],
      consejos: [
        'The kitchen screen refreshes automatically every 5 seconds and shows the last update time in the header.',
        'You can return to the module settings at any time by clicking «Settings» in the top-right corner.',
      ],
    },
  ],
}
