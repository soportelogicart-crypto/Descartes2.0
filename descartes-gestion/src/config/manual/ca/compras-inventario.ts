import type { CapituloManual } from '../types'

export const capituloComprasInventario: CapituloManual = {
  id: 'compras-inventario',
  numero: '5',
  titulo: 'Compres, Inventari i Etiquetes',
  descripcion:
    'Gestió d\'albarans de compra, recepció d\'estoc pendent, comandes a proveïdor, consulta de factures, recompte d\'inventari i cua d\'etiquetes.',
  guias: [
    {
      id: 'compras-albaranes-listado',
      titulo: 'Albarans de compra: cerca i consulta',
      resumen:
        'Com localitzar albarans de compra al llistat general, filtrar per proveïdor o número i distingir-ne l\'estat d\'estoc o comptabilitat.',
      rutas: ['/compras', '/compras/albaranes'],
      etiquetas: [
        'compres',
        'albarans',
        'albara de compra',
        'entrades',
        'mercaderia',
        'proveidor',
        'el seu albara',
        'flags',
        'devolucio',
        'estoc',
      ],
      pasos: [
        {
          titulo: 'Accedir al llistat d\'albarans',
          detalle:
            'En entrar a Compres s\'obre directament Albarans de compra amb la botiga del teu lloc preseleccionada i l\'interval de dates de l\'any en curs.',
        },
        {
          titulo: 'Aplicar filtres al panell Cerca',
          detalle:
            'Al panell esquerre pots filtrar per Botiga, dates Des de i Fins a, Proveïdor (escrivint codi o nom, o usant la lupa per obrir Cercar proveïdor), Magatzem, Albarà i El seu albarà, i prémer Cercar.',
        },
        {
          titulo: 'Filtrar i ordenar des de les columnes de la taula',
          detalle:
            'Escriu a la casella sota cada capçalera per afinar els resultats i prem el títol d\'una columna per ordenar. Les columnes Albarà, El seu alb. i Proveïdor consulten tota la base de dades; la resta filtra les files ja carregades. Prem Netejar filtres per restablir-les.',
        },
        {
          titulo: 'Interpretar la columna Flags i obrir la fitxa',
          detalle:
            'A la columna Flags veuràs els indicadors del document: Dev (albarà de devolució o abonament), Stock (existències ja actualitzades) i Ctb (traspassat a comptabilitat). Fes clic al número d\'albarà o doble clic a la fila per obrir-ne la fitxa, o prem Nou albarà per registrar una entrada.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Localitzar un albarà per la referència del proveïdor',
          escenario:
            'Un proveïdor et reclama el document ALB-2026-884 i no recordes la data exacta d\'entrada.',
          resultado:
            'Buida o amplia les dates si és d\'un altre exercici, escriu 884 a El seu albarà o directament al filtre de la columna El seu alb. i prem el número d\'albarà per obrir la fitxa.',
        },
      ],
      consejos: [
        'Si l\'albarà que cerques és d\'un altre exercici, revisa els camps Des de i Fins a perquè per defecte mostren de l\'1 de gener al 31 de desembre de l\'any en curs.',
        'Els albarans amb l\'indicador Ctb ja estan traspassats a comptabilitat i s\'obriran en mode només lectura.',
      ],
    },
    {
      id: 'compras-albaran-ficha',
      titulo: 'Crear, editar i gestionar un albarà de compra',
      resumen:
        'Alta guiada d\'albarans de compra, importació de línies des de PDF o CSV, traçabilitat de l\'empleat, transport, actualització d\'estoc, abonaments i generació d\'etiquetes.',
      rutas: ['/compras/albaranes/nuevo'],
      etiquetas: [
        'nou albara',
        'albara compra',
        'empleat',
        'caixer',
        'importar pdf',
        'csv',
        'transport',
        'marge',
        'pvp',
        'actualitzar estoc',
        'recuperar',
        'abonar',
        'devolucio',
        'venda client',
        'etiquetes',
      ],
      pasos: [
        {
          titulo: 'Completar l\'alta guiada en tres passos',
          detalle:
            'En prémer Nou albarà segueix els passos de la barra superior: 1. Botiga (confirma la botiga i prem Continuar), 2. Proveïdor (escriu el codi o prem Cercar proveïdor / F4) i 3. Línies. El número d\'albarà s\'assigna en prémer Desar.',
        },
        {
          titulo: 'Omplir la capçalera i l\'empleat responsable',
          detalle:
            'Completa Data, El seu albarà, Magatzem, Projecte i Observacions. Al camp Empleat indica qui recepciona la mercaderia (pots cercar-lo amb la lupa) per mantenir la traçabilitat. A Més dades de la compra pots introduir Transport, Brut + trans. o Coef. transport i revisar Imp. + transport, Total a PVP i % Marge.',
        },
        {
          titulo: 'Introduir línies manualment o importar PDF / CSV',
          detalle:
            'Prem F3 per saltar a les línies o usa + Línia. A Article escriu el codi o EAN i prem Retorn (o F4 per cercar); si no existeix, l\'app t\'oferirà donar-lo d\'alta. Completa Magatzem de línia, Lot, Quant., Preu i descomptes (Dte1, Dte2, Dte3). També pots arrossegar un PDF digital o CSV a la zona Arrossegueu l\'albarà del proveïdor aquí per validar i bolcar les línies.',
        },
        {
          titulo: 'Revisar avisos de cost, PVP i desar',
          detalle:
            'Si el proveïdor no coincideix amb l\'habitual de l\'article o si canvia el cost respecte a la referència, el sistema et preguntarà si vols actualitzar el proveïdor habitual o modificar el preu de venda (PVP). En edició, cada línia es desa en completar-la i el botó Desar actualitza la capçalera.',
        },
        {
          titulo: 'Actualitzar estoc, recuperar o fer accions posteriors',
          detalle:
            'Amb l\'albarà desat, prem Actualitzar per aplicar les entrades (o sortides si és devolució) a l\'estoc del magatzem i del mes de la data de l\'albarà. Si necessites corregir-lo després, usa Recuperar per revertir l\'estoc i desbloquejar-lo (sempre que no estigui en TrasCtb).',
        },
        {
          titulo: 'Imprimir, abonar, generar venda o enviar a etiquetes',
          detalle:
            'Des de la barra superior pots Imprimir en A4, prémer Abonar per crear un albarà de devolució seleccionant les línies, o Esborrar si encara no està actualitzat ni comptabilitzat. Quan l\'albarà està actualitzat també pots prémer Venda client per generar una venda a PVP de tarifa, i des del bloc de línies prémer Etiquetes per encuar els seus articles i Veure cua per obrir Etiquetes.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Recepcionar un albarà amb ports i imprimir-ne les etiquetes',
          escenario:
            'Reps un enviament de 15 referències amb un PDF del proveïdor i 18,50 EUR de transport.',
          resultado:
            'Després d\'indicar botiga, proveïdor i empleat, arrossegues el PDF a la zona d\'importació, revises les línies bolcades, anotes 18,50 a Transport dins de Més dades de la compra, deses i prems Actualitzar per sumar l\'estoc i Etiquetes per enviar els articles a la cua d\'impressió.',
        },
      ],
      consejos: [
        'Abans d\'arrossegar un PDF o CSV de proveïdor has d\'haver seleccionat el proveïdor a la capçalera; en cas contrari la zona d\'importació no estarà disponible.',
        'En desar un albarà de compra l\'estoc no canvia automàticament: has de prémer Actualitzar a la fitxa o fer-ho des de Pendents d\'estoc.',
        'Si actives transport a la capçalera, el sistema t\'avisarà que el cost del transport es repercutirà en el Preu CT de totes les línies en desar.',
      ],
    },
    {
      id: 'compras-pendientes-stock',
      titulo: 'Recepció d\'albarans pendents d\'estoc',
      resumen:
        'Safata dedicada als albarans de compra registrats que encara no han sumat o restat existències al magatzem.',
      rutas: ['/compras/pendientes-stock'],
      etiquetas: [
        'pendents d\'estoc',
        'pendents estoc',
        'actualitzar estoc',
        'recepcio',
        'entrades pendents',
        'magatzem',
        'estoc',
      ],
      pasos: [
        {
          titulo: 'Obrir la safata Pendents d\'actualitzar estoc',
          detalle:
            'Accedeix a Pendents d\'estoc dins de Compres. La vista mostra únicament els albarans sense estoc aplicat i deixa els camps Des de i Fins a buits perquè no quedin documents antics ocults.',
        },
        {
          titulo: 'Filtrar per botiga, magatzem o proveïdor',
          detalle:
            'Utilitza el panell Cerca o els filtres de columna per localitzar els albarans pendents d\'una botiga, un magatzem o un proveïdor concret.',
        },
        {
          titulo: 'Revisar la fitxa abans d\'aplicar estoc si cal',
          detalle:
            'Fes clic al número d\'albarà o doble clic a la fila per obrir la fitxa en mode revisió. Si necessites ajustar quantitats, preus o magatzem, prem Modificar, desa els canvis i després aplica l\'estoc.',
        },
        {
          titulo: 'Confirmar l\'actualització d\'estoc',
          detalle:
            'Prem el botó Actualitzar a la columna Estoc del llistat (o a la barra superior de la fitxa) i confirma l\'avís. L\'estoc s\'aplica al magatzem de cada línia i al mes de la data de l\'albarà, i el document desapareix de la safata de pendents.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Validar la mercaderia recepcionada al final de la jornada',
          escenario:
            'Durant el matí s\'han donat d\'alta tres albarans en esborrany mentre es comprovaven les caixes físicament.',
          resultado:
            'Entres a Pendents d\'estoc, obres l\'albarà que tenia una diferència de quantitat per corregir-lo i després prems Actualitzar als tres documents per incorporar les existències al magatzem.',
        },
      ],
      consejos: [
        'Un cop actualitzat l\'estoc, l\'albarà queda bloquejat en situació ACTUALITZAT; si detectes un error després, obre\'l des d\'Albarans de compra i prem Recuperar.',
        'Si un albarà apareix marcat com a Ctb (traspassat a comptabilitat), el botó Actualitzar queda deshabilitat.',
      ],
    },
    {
      id: 'compras-pedidos-proveedor',
      titulo: 'Comandes a proveïdor i recepció de mercaderia',
      resumen:
        'Com crear i consultar comandes a proveïdor, controlar-ne la situació (pendent, parcial o servida) i generar albarans de compra en rebre la mercaderia.',
      rutas: ['/compras/pedidos', '/compras/pedidos/nuevo'],
      etiquetas: [
        'comandes',
        'comanda a proveidor',
        'compres comandes',
        'rebre comanda',
        'recepcio parcial',
        'pendent',
        'parcial',
        'servida',
      ],
      pasos: [
        {
          titulo: 'Consultar i filtrar comandes a proveïdor',
          detalle:
            'A Comandes a proveïdor utilitza el panell Cerca per filtrar per Botiga, Des de, Fins a, Proveïdor, Magatzem, Comanda i Situació (Pendent, Parcial o Servida). A la taula, les columnes Comanda i Proveïdor cerquen a tota la base de dades.',
        },
        {
          titulo: 'Crear una nova comanda guiada',
          detalle:
            'Prem Nova comanda i completa els tres passos: 1. Botiga (Continuar), 2. Proveïdor (Cercar proveïdor o F4) i 3. Línies. A la capçalera pots indicar Data, D. màx. recep., Magatzem, Venedor, Observacions i, a Més dades de la comanda, Observacions internes.',
        },
        {
          titulo: 'Afegir articles i desar la comanda',
          detalle:
            'En passar a les línies la capçalera es plega per deixar més espai (pots reobrir-la amb Capçalera o Ocultar capçalera). Introdueix cada article amb codi + Retorn o F4, la quantitat Demanada, Preu i % Dte, i prem Desar per assignar el número de comanda. També pots usar Imprimir per treure el document en A4.',
        },
        {
          titulo: 'Rebre mercaderia i generar l\'albarà de compra',
          detalle:
            'En una comanda Pendent o Parcial (fora del mode edició), prem Rebre per obrir Generar albarà de compra. Indica Data albarà, El seu albarà i Magatzem, ajusta la columna A rebre (o usa Tot el pendent / Netejar) i prem Crear albarà.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Recepció parcial d\'una comanda',
          escenario:
            'Vas demanar 20 unitats d\'un article i el proveïdor n\'entrega avui només 12.',
          resultado:
            'Prems Rebre a la comanda, escrius 12 a A rebre i prems Crear albarà. Es genera l\'albarà de compra per aquestes 12 unitats i la comanda passa a situació Parcial amb 8 unitats pendents per a una propera recepció.',
        },
      ],
      consejos: [
        'La quantitat Servida només s\'actualitza mitjançant el botó Rebre; no s\'edita a mà a les línies.',
        'Les línies que ja tenen quantitat servida superior a zero no es poden eliminar ni canviar d\'article, i quan la comanda passa a Servida queda en mode només lectura.',
        'Recorda que l\'albarà de compra creat en rebre la comanda ha d\'actualitzar el seu estoc per incrementar les existències del magatzem.',
      ],
    },
    {
      id: 'compras-facturas-proveedor',
      titulo: 'Factures de proveïdor (consulta)',
      resumen:
        'Com cercar factures de proveïdor registrades i revisar-ne la capçalera, el desglossament de bases imposables i IVA i el calendari de venciments.',
      rutas: ['/compras/facturas'],
      etiquetas: [
        'factures compra',
        'factures proveidor',
        'bases',
        'iva',
        'recarrec',
        'venciments',
        'la seva factura',
        'pagaments proveidor',
      ],
      pasos: [
        {
          titulo: 'Filtrar el llistat de factures de proveïdor',
          detalle:
            'A Factures de proveïdor defineix l\'interval de dates Des de i Fins a (per defecte mostra la data d\'avui) i, si ho necessites, filtra per Proveïdor (amb lupa), Factura, La seva factura o Estat. Prem Cercar per consultar.',
        },
        {
          titulo: 'Revisar el resum del llistat',
          detalle:
            'La taula mostra Data, Factura, La seva factura, Proveïdor, Estat, F. Pagament i la suma de Base. Usa la paginació inferior si hi ha diverses pàgines de resultats.',
        },
        {
          titulo: 'Obrir el detall d\'una factura',
          detalle:
            'Fes clic al número de factura o doble clic a la fila per obrir-ne la fitxa en mode només lectura. Veuràs tres blocs: Capçalera (números, data, estat, proveïdor i forma de pagament), Bases i IVA (Base imposable, % IVA, % Recàrrec i Quota IVA) i Venciments (data, import i estat de fins a sis venciments). Prem Llistat per tornar.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Comprovar els venciments d\'una factura rebuda',
          escenario:
            'Necessites confirmar en quines dates i per quins imports vencen els pagaments de la factura 1045 d\'un proveïdor.',
          resultado:
            'Amplies l\'interval de dates a Factures de proveïdor, cerques 1045 al camp Factura, obres la fitxa i consultes la taula Venciments amb cada data, import i estat.',
        },
      ],
      consejos: [
        'Aquesta pantalla és de consulta (només lectura): permet verificar bases, quotes d\'IVA i venciments, però no crear ni modificar factures de proveïdor.',
        'En obrir el llistat, Des de i Fins a agafen per defecte el dia actual; amplia les dates si no apareixen factures de dies anteriors.',
      ],
    },
    {
      id: 'inventario-recuento',
      titulo: 'Recompte d\'inventari i regularització d\'estoc',
      resumen:
        'Com congelar l\'estoc d\'un magatzem, comptar unitats manualment, en paper o amb lectura per foto/PDF, revisar diferències en vista prèvia i regularitzar les existències.',
      rutas: ['/inventario'],
      etiquetas: [
        'inventari',
        'recompte',
        'estoc',
        'regularitzar',
        'congelar estoc',
        'full de recompte',
        'ocr',
        'foto',
        'pdf',
        'diferencies',
        'magatzem',
      ],
      pasos: [
        {
          titulo: 'Seleccionar magatzem i filtres de congelació',
          detalle:
            'A Recompte d\'inventari tria el Magatzem de la botiga activa. A Opcions configura Excloure baixes (Sí o No) i Reserves (No afegir o Afegir com a inventariades). Si només vols inventariar una part del catàleg, acota els Intervals (Família, Subfamília, Agrupació, Article o Proveïdor) usant els camps Des de i Fins a amb la seva lupa.',
        },
        {
          titulo: 'Congelar l\'estoc del magatzem',
          detalle:
            'Prem Congelar estoc i confirma l\'avís. El sistema fa la foto de l\'estoc actual dels articles inclosos al filtre per començar el recompte.',
        },
        {
          titulo: 'Anotar quantitats manualment o imprimir el full de recompte',
          detalle:
            'Per comptar directament en pantalla o amb lector, introdueix Article / EAN i Quantitat i prem Afegir. Si prefereixes comptar en paper, prem Full de recompte, tria si vols Mostrar estoc teòric i com ordenar dins de cada família (Codi o Descripció) i prem Imprimir full.',
        },
        {
          titulo: 'Carregar un full omplert a mà amb foto o PDF',
          detalle:
            'Prem Llegir full (foto / PDF) per obrir l\'assistent de lectura. Usa Seleccionar fotos o PDF o Fer foto amb càmera (fins a 20 pàgines), prem Interpretar i revisa les files detectades (les dubtoses queden marcades). Tria si vols Fixar quantitat comptada o Sumar al que ja s\'ha comptat i aplica el lot al recompte.',
        },
        {
          titulo: 'Corregir línies i revisar la Vista prèvia',
          detalle:
            'Marca Només amb diferència per centrar-te en els desquadraments o usa el botó Corregir en una fila (Desar, Sense comptar o Cancel·lar). Abans de tancar, prem Vista prèvia per calcular els canvis respecte a l\'estoc real actual (Congelat, Estoc real, Comptat, Diferència i Import a preu mitjà); des d\'allà pots Imprimir informe o Exportar CSV.',
        },
        {
          titulo: 'Regularitzar l\'estoc o descartar el recompte',
          detalle:
            'Prem Actualitzar estoc: el sistema recalcularà la vista prèvia del moment i et demanarà confirmació indicant quants articles canvien i quants sense comptar passaran a zero. En confirmar es regularitza l\'estoc i es tanca el recompte. Si vols cancel·lar sense tocar l\'estoc, prem Descartar.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Inventari parcial d\'una família amb full en paper i foto',
          escenario:
            'Vols regularitzar únicament la família 04 del magatzem principal sense interrompre la feina de la resta de seccions.',
          resultado:
            'Indiques 04 a Família Des de i Fins a, prems Congelar estoc, imprimeixes el Full de recompte a cegues, puges la foto del full omplert amb Llegir full (foto / PDF), revises la Vista prèvia i confirmes Actualitzar estoc.',
        },
      ],
      consejos: [
        'Tot article congelat que quedi sense comptar passarà a estoc zero en prémer Actualitzar estoc.',
        'Si ja tens un recompte en marxa en aquell magatzem i tornes a prémer Congelar estoc, el recompte anterior se substitueix i es perden les quantitats ja anotades.',
        'Qualsevol canvi al recompte invalida la Vista prèvia anterior; convé consultar-la de nou just abans de confirmar Actualitzar estoc.',
      ],
    },
    {
      id: 'etiquetas-cola',
      titulo: 'Cua d\'impressió d\'etiquetes',
      resumen:
        'Com afegir articles a la cua d\'etiquetes, ajustar còpies, previsualitzar el format del lloc i llançar la impressió en lot.',
      rutas: ['/etiquetas'],
      etiquetas: [
        'etiquetes',
        'cua d\'etiquetes',
        'codi de barres',
        'ean',
        'imprimir etiquetes',
        'plantilla',
        'format',
        'copies',
        'lloc',
      ],
      pasos: [
        {
          titulo: 'Comprovar el filtre de lloc i botiga',
          detalle:
            'La cua d\'etiquetes és compartida a la base de dades i cada línia desa el lloc que la va generar (per exemple des d\'un albarà de compra). Per defecte estan marcades Només lloc i Només botiga per mostrar només les teves etiquetes; desmarca-les si necessites veure les d\'altres llocs.',
        },
        {
          titulo: 'Afegir articles manualment o amb escàner',
          detalle:
            'A la barra superior introdueix el codi, codi alternatiu o EAN a Article / EAN (el camp recupera el focus automàticament per a escàner, i disposa de lupa per a Cercar article), indica el número de Còpies i prem Afegir o Retorn.',
        },
        {
          titulo: 'Ajustar còpies i depurar la cua',
          detalle:
            'Pots canviar la Quantitat de còpies directament a cada fila de la taula. Usa les caselles de selecció per treballar amb diverses línies, Treure per esborrar una fila concreta, o Treure selecció i Treure pàgina per netejar en lot.',
        },
        {
          titulo: 'Triar format, previsualitzar i imprimir',
          detalle:
            'Selecciona el Format (plantilla d\'etiqueta disponible per al teu lloc) i comprova la Impressora mostrada. Prem Preview en una fila o Vista prèvia a la barra per revisar el disseny real, i utilitza Imprimir selecció o Imprimir totes (pàgina) per confirmar i enviar el lot a la impressora.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Etiquetar mercaderia acabada d\'entrar des de compres',
          escenario:
            'Acabes de prémer Etiquetes dins d\'un albarà de compra i vols imprimir només alguns articles amb 2 còpies cadascun.',
          resultado:
            'Obres Cua d\'etiquetes (o prems Veure cua des de l\'albarà), ajustes la columna Quantitat a 2 a les files desitjades, marques les seves caselles, tries el Format de prestatgeria i prems Imprimir selecció.',
        },
      ],
      consejos: [
        'Si aquest equip no té un lloc configurat, el filtre Només lloc mostrarà un avís i no podràs imprimir fins a configurar el lloc.',
        'Pots enviar automàticament totes les línies d\'un albarà de compra a aquesta cua usant el botó Etiquetes dins de la fitxa de l\'albarà.',
      ],
    },
  ],
}
