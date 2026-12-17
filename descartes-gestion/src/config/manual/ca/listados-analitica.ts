import type { CapituloManual } from '../types'

export const capituloListadosAnalitica: CapituloManual = {
  id: 'listados-analitica',
  numero: '7',
  titulo: 'Llistats, Analítica i Control Horari',
  descripcion:
    'Catàleg d\'informes, anàlisi d\'estoc i ABC, llistats de vendes i clients, comissions, finances, Norma 43, amortitzacions i control horari.',
  guias: [
    {
      id: 'listados-hub',
      titulo: 'Catàleg de llistats i informes',
      resumen:
        'Punt d\'entrada central a tots els informes de Descartes 2.0 i als accessos ràpids cap a pantalles operatives d\'altres mòduls.',
      rutas: ['/listados'],
      etiquetas: [
        'llistats',
        'informes',
        'hub',
        'catàleg',
        'cercador',
        'recents',
        'permisos',
        'accessos',
      ],
      pasos: [
        {
          titulo: 'Cercar un informe per nom o paraula clau',
          detalle:
            'Escriu al cercador superior («Cerca informe: estoc, abc, iva…») per filtrar les targetes en temps real per títol, descripció o paraules clau sense distingir accents.',
        },
        {
          titulo: 'Utilitzar la barra de Recents',
          detalle:
            'Quan el cercador està buit, a la part superior apareix el bloc Recents amb els darrers informes que has obert per tornar-hi amb un clic.',
        },
        {
          titulo: 'Navegar per categories i tipus de targeta',
          detalle:
            'Les targetes s\'agrupen en Mestres, Vendes, Compres, Estoc i Fiscal i cobraments. L\'etiqueta Informe indica una consulta que es genera en pantalla; l\'etiqueta Accés obre una pantalla operativa de Vendes, Compres, Facturació o Manteniment.',
        },
        {
          titulo: 'Obrir un informe o revisar permisos',
          detalle:
            'Prem sobre qualsevol targeta amb estat Obrir per entrar a l\'informe. Si una targeta apareix atenuada amb l\'avís Sense permís, el teu rol no té activat el permís de lectura per a aquest llistat a Manteniment → Rols.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Localitzar ràpidament l\'informe de clients inactius',
          escenario:
            'Necessites treure un llistat de clients que fa mesos que no compren i no recordes en quina categoria és.',
          resultado:
            'Escriu «inactius» al cercador del catàleg; quedarà visible la targeta Segmentació i inactius llesta per prémer Obrir.',
        },
      ],
      consejos: [
        'Des de qualsevol informe pots tornar al catàleg amb l\'enllaç «← Llistats» de la capçalera.',
        'Els informes es generen primer en pantalla perquè verifiquis les dades abans de prémer Excel o Imprimir.',
      ],
    },
    {
      id: 'listados-stock-inventario',
      titulo: 'Llistat d\'estoc, estoc sota mínims i anàlisi d\'inventari',
      resumen:
        'Consulta existències valorades per magatzem i agrupació, detecta articles per sota de l\'estoc mínim i analitza productes sense vendes, amb excés de cobertura o amb anomalies.',
      rutas: ['/listados/stock', '/listados/stock-minimos', '/listados/stock-analisis'],
      etiquetas: [
        'estoc',
        'existències',
        'inventari',
        'magatzem',
        'mínims',
        'reposició',
        'sense vendes',
        'excés estoc',
        'cobertura',
        'anomalies',
      ],
      pasos: [
        {
          titulo: 'Triar l\'agrupació al Llistat d\'estoc',
          detalle:
            'A /listados/stock selecciona com agrupar les existències: Macrofamílies, Subfamílies, Famílies, Articles, Agrupacions o Proveïdors. Des del formulari pots tornar al selector amb «← Llistat d\'estoc».',
        },
        {
          titulo: 'Configurar Opcions i Intervals al Llistat d\'estoc',
          detalle:
            'Ajusta les opcions de filtratge d\'existències (Tipus de cerca a Articles o Estoc en agrupats: TOTS, ESTOC SUPERIOR 0, ESTOC MENOR 0, ESTOC DIFERENT 0, ESTOC IGUAL 0 o BLOQUEJAT VENDA), Im. articles, Tarifa/Preu, Magatzems i Format. A Intervals pots acotar Any, Mes, Magatzem, família, article o proveïdor utilitzant els botons de lupa; a Articles també disposes d\'Última venda, Data alta, Últ. compra i Ubicació.',
        },
        {
          titulo: 'Generar, exportar o imprimir existències',
          detalle:
            'Prem Generar (o recorre els camps amb Retorn fins a l\'últim per llançar la consulta). Si es mostra el detall d\'articles veuràs P.Mitjà, Estoc, Uni, Emp. Uni, Valor PM i Valor PU amb totals per grup i TOTAL MAGATZEM. Després pots prémer Excel o Imprimir.',
        },
        {
          titulo: 'Revisar Estoc sota mínims',
          detalle:
            'Obre Estoc sota mínims (/listados/stock-minimos), selecciona un Magatzem concret o Tots i prem Generar. La taula mostra Estoc, Mínim, Òptim, les unitats que Falten ressaltades en vermell i el proveïdor, amb opcions d\'Excel i Vista prèvia / Imprimir.',
        },
        {
          titulo: 'Detectar articles parats, excés o anomalies a Anàlisi d\'inventari',
          detalle:
            'A Anàlisi d\'inventari (/listados/stock-analisis) tria el mode a Anàlisi: Sense vendes (amb estoc), Excés d\'estoc (cobertura) o Anomalies d\'inventari. Defineix la Finestra (dies), la Cobertura màx. si tries excés i opcionalment una Família amb la lupa; prem Generar informe per revisar estoc, unitats venudes, comprades, cobertura i motiu, i exporta amb Excel (CSV) o Imprimir.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Detectar articles amb estoc sense vendes en els darrers 180 dies',
          escenario:
            'Vols preparar una liquidació d\'una família concreta que acumula existències sense rotació.',
          resultado:
            'A Anàlisi d\'inventari selecciona «Sense vendes (amb estoc)», indica 180 a Finestra (dies), cerca la família amb la lupa i prem Generar informe; obtindràs els articles amb estoc positiu sense sortides en aquell període llestos per exportar a Excel (CSV).',
        },
      ],
      consejos: [
        'Al Llistat d\'estoc, en triar o escriure un valor «Des de» en un interval amb lupa, el camp «Fins a» pren el mateix codi automàticament; canvia\'l si necessites un rang ampli.',
        'Si deixes Any i Mes buits al Llistat d\'estoc no s\'acota el període del registre d\'estoc.',
        'El llistat desa els filtres i el darrer resultat en sessió mentre canvies de pestanya; si apareix l\'avís de límit de files, acota els intervals.',
      ],
    },
    {
      id: 'listados-abc-ventas-compras',
      titulo: 'ABC de vendes i ABC de compres',
      resumen:
        'Anàlisi ABC de vendes i compres amb múltiples dimensions d\'agrupació, càlcul d\'imports, costos, marges, percentatges sobre total i exportació a Excel o impressió.',
      rutas: ['/listados/abc-ventas', '/listados/abc-compras'],
      etiquetas: [
        'abc',
        'abc vendes',
        'abc compres',
        'marge',
        'rendibilitat',
        'rànquing',
        'hores',
        'setmanal',
        'dies setmana',
        'proveïdors',
        'famílies',
      ],
      pasos: [
        {
          titulo: 'Seleccionar la dimensió a ABC de vendes',
          detalle:
            'A /listados/abc-ventas (també accessible des de /ventas/abc) tria una de les 14 dimensions disponibles: Dies de la setmana, Setmanal, Hores, Macrofamílies, Subfamílies, Famílies, Articles, Agrupacions, Clients, Proveïdors, Seccions, Subseccions, Perfils o Venedor.',
        },
        {
          titulo: 'Ajustar Opcions i Intervals a ABC de vendes',
          detalle:
            'Configura Ordre, Divisa, IVA, Im. articles, Valor i Tipus venda. Segons la dimensió apareixen controls addicionals com Agrupació, Format, Dia setmana, Desglossament, Interval, Gràfic per o Tipus gestió (per exemple, matriu de Venda horària o gràfic de barres per hores/dies). A Intervals indica Data des de/fins a i els filtres específics de la dimensió utilitzant les lupes.',
        },
        {
          titulo: 'Consultar i exportar l\'informe ABC de vendes',
          detalle:
            'Prem Generar (si deixes les dates buides consulta sense límit temporal). Revisa unitats, descomptes, import, cost, marge, %Marge i %Sob.Tot, i utilitza Excel (CSV) o Imprimir. Per canviar de dimensió prem «← ABC de vendes».',
        },
        {
          titulo: 'Seleccionar la dimensió a ABC de compres',
          detalle:
            'A /listados/abc-compras tria entre les 9 dimensions: Macrofamílies, Subfamílies, Famílies, Articles, Agrupacions, Proveïdors, Seccions, Subseccions o Magatzems.',
        },
        {
          titulo: 'Filtrar i generar l\'ABC de compres',
          detalle:
            'A Opcions defineix Ordre, Divisa, Im. articles i, quan correspongui, Format, Valor i Només actualitzat estoc. Completa Data i els intervals disponibles (proveïdor, magatzem, família, article, lot, etc.), prem Generar i exporta amb Excel (CSV) o Imprimir.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Analitzar quines franges horàries generen més vendes',
          escenario:
            'Vols ajustar els torns de botiga sabent en quines hores es concentra la facturació del darrer mes.',
          resultado:
            'Obre ABC de vendes → Hores, indica el mes a Data des de/fins a, selecciona Gràfic per Import i prem Generar; veuràs el desglossament per hora amb tiquets, unitats, import, marge i el gràfic de barres sota la taula.',
        },
      ],
      consejos: [
        'A ABC de vendes, cada dimensió mostra únicament les opcions i intervals que li apliquen; en canviar de dimensió es netegen els intervals anteriors.',
        'Recorda que els permisos de cada dimensió d\'ABC de vendes i ABC de compres es poden concedir o restringir de manera individual a Manteniment → Rols.',
      ],
    },
    {
      id: 'listados-ventas-tickets-comparativa',
      titulo: 'Informe de tiquets, detall de vendes i comparativa de períodes',
      resumen:
        'Consulta el diari de tiquets de taulell en diferents formats, revisa cada línia venuda agrupada per client i compara l\'evolució de vendes entre dos períodes.',
      rutas: ['/listados/informe-tickets', '/listados/detalle-ventas', '/listados/comparativa-ventas'],
      etiquetas: [
        'tiquets',
        'diari de vendes',
        'detall de vendes',
        'qui va comprar',
        'albarans',
        'comparativa vendes',
        'evolució',
        'períodes',
        'variació',
      ],
      pasos: [
        {
          titulo: 'Generar l\'Informe de tiquets',
          detalle:
            'A /listados/informe-tickets selecciona Divisa i Format (Desglossat, Resumit, Super Resumit o Exportar). Acota els Intervals (Botiga, Lloc, Sessió, Data, Agent, Representant, Client, Tiquet, Origen, Venedor) i prem Generar per veure la vista prèvia en format pàgina; després utilitza Excel (CSV) o Imprimir.',
        },
        {
          titulo: 'Filtrar el Detall de vendes per client i article',
          detalle:
            'A /listados/detalle-ventas indica Des de, Fins a, Botiga i Vendes (Totes (albarans i tiquets), Només albarans o Només tiquets). Desplega Més filtres per acotar rangs des de/fins a per Article o Client (amb lupa), Família, Subfamília, MacroFamília, Agrupació, Lloc, Venedor, Proveïdor, Secció, Subsecció, Activitat, Codi postal, Tipus de descompte, Factura o Lot.',
        },
        {
          titulo: 'Revisar subtotals per client a Detall de vendes',
          detalle:
            'Prem Generar per veure cada albarà o tiquet agrupat per client amb Data, Document, Article, Descripció, Preu, Unitats, Dte., Import, Total client i Total general. Exporta amb Excel o imprimeix amb Vista prèvia / Imprimir.',
        },
        {
          titulo: 'Comparar dos rangs de dates a Comparativa de vendes',
          detalle:
            'A /listados/comparativa-ventas tria Agrupar per (Família, Article, Client o Empleat) i defineix Període A des de/fins a i Període B des de/fins a (per defecte compara el que porta de l\'any actual davant del mateix rang de l\'any anterior).',
        },
        {
          titulo: 'Analitzar variacions en import i percentatge',
          detalle:
            'Prem Generar informe per consultar la barra superior amb els totals d\'ambdós períodes i la taula amb Import A, Uds A, Import B, Uds B, Diferència i Var. %. Utilitza Excel (CSV) o Imprimir per compartir l\'anàlisi.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Comprovar quins clients han comprat un article concret aquest any',
          escenario:
            'Necessites avisar tots els clients que van comprar una referència específica per oferir-los un recanvi o millora.',
          resultado:
            'A Detall de vendes desplega Més filtres, selecciona l\'article a Article des de i fins a amb la lupa i prem Generar; veuràs cada client amb els seus documents, dates i unitats comprades.',
        },
      ],
      consejos: [
        'A Informe de tiquets, el format Exportar desglossa cada tiquet per percentatge d\'IVA (Base, IVA, Recàrrec i Import), útil per lliurar a la gestoria.',
        'A Detall de vendes i Informe de tiquets la data inicial no pot ser posterior a la data final.',
      ],
    },
    {
      id: 'listados-clientes-crm',
      titulo: 'Informe de clients, extracte i segmentació i inactius',
      resumen:
        'Filtra la teva cartera de clients per dades comercials i fidelització, revisa l\'extracte de moviments i saldo d\'un client i segmenta compradors actius o inactius.',
      rutas: ['/listados/clientes', '/listados/extracto-clientes', '/listados/clientes-segmentacion'],
      etiquetas: [
        'clients',
        'informe clients',
        'fidelització',
        'targeta',
        'punts',
        'extracte',
        'saldo',
        'risc',
        'segmentació',
        'inactius',
        'crm',
      ],
      pasos: [
        {
          titulo: 'Cercar clients a l\'Informe de clients',
          detalle:
            'A /listados/clientes utilitza la cerca lliure (codi, nom, NIF, telèfon, email, targeta…) i els desplegables Fidelització (Tots, Amb fidelització, Sense fidelització), Estat (Actius, De baixa, Tots), Botiga i Ordenar per. Prem Netejar filtres si vols reiniciar tots els camps.',
        },
        {
          titulo: 'Aplicar criteris avançats de zona, compres i fidelització',
          detalle:
            'Obre Més filtres per combinar Població, Província, C. postal, País, Venedor, Activitat, Forma de pagament, Tipologia, rangs de dates d\'alta o última compra, Sense comprar des de, Núm. targeta fidelització, Punts mínims, Accepta publicitat, Amb email i Amb telèfon. Prem Generar i després Excel o Vista prèvia / Imprimir.',
        },
        {
          titulo: 'Consultar l\'Extracte de clients',
          detalle:
            'A /listados/extracto-clientes selecciona el Client (obligatori, per codi o amb la lupa), indica Des de, Fins a i opcionalment Botiga, i prem Generar. A la capçalera veuràs Saldo anterior, Saldo final període i Risc acumulat.',
        },
        {
          titulo: 'Revisar el detall de Deure, Haver i Saldo',
          detalle:
            'La taula mostra cronològicament factures, albarans sense facturar i cobraments registrats a la data de cobrament de l\'albarà, arrossegant el saldo des del saldo anterior. Exporta l\'extracte amb Excel o imprimeix amb Vista prèvia / Imprimir.',
        },
        {
          titulo: 'Segmentar cartera i localitzar inactius',
          detalle:
            'A Segmentació de clients i inactius (/listados/clientes-segmentacion) defineix Dies inactiu (90 per defecte), Mín. compres, Mín. import (€), un rang Des de/Fins a opcional, una Família amb la lupa i marca Només inactius si vols centrar-te únicament en clients sense compres recents. Prem Generar informe per veure Segment, Compres, Import, Tiquet mitjà, Última compra, Dies sense comprar i Contacte.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Obtenir un llistat de clients habituals inactius per a campanya de reactivació',
          escenario:
            'Vols contactar amb clients que hagin fet almenys 3 compres però faci més de 120 dies que no tornen.',
          resultado:
            'A Segmentació de clients i inactius escriu 120 a Dies inactiu, 3 a Mín. compres, marca Només inactius i prem Generar informe; exporta la taula a Excel (CSV) amb telèfon i email per a la campanya.',
        },
      ],
      consejos: [
        'A l\'Informe de clients, «Amb fidelització» filtra els clients que tenen assignat un número de targeta de fidelització.',
        'A l\'Extracte de clients no s\'inclouen liquidacions de rebuts sense data a la base de dades; comprova sempre la dada de Risc acumulat per veure el saldo actual.',
      ],
    },
    {
      id: 'listados-comisiones-pedidos-pendientes',
      titulo: 'Comissions de comandes i albarans i comandes pendents de lliurament',
      resumen:
        'Calcula comissions de proveïdors i treballadors sobre comandes o sobre albarans ja servits i controla les comandes amb mercaderia pendent de lliurar.',
      rutas: [
        '/listados/comisiones-proveedor',
        '/listados/comisiones-trabajadores',
        '/listados/comisiones-albaranes',
        '/listados/pedidos-pendientes-entrega',
      ],
      etiquetas: [
        'comissions',
        'comissionistes',
        'proveïdor',
        'treballadors',
        'albarans',
        'liquidació',
        'comandes pendents',
        'lliurament parcial',
        'sense albarà',
      ],
      pasos: [
        {
          titulo: 'Consultar Comissions de proveïdor o de treballadors sobre comandes',
          detalle:
            'Obre /listados/comisiones-proveedor o /listados/comisiones-trabajadores, selecciona Des de, Fins a i Botiga, i desplega Més filtres si necessites acotar per rang de Comanda, Client o Proveïdor/Treballador. Prem Generar per veure l\'import de la comanda i la comissió calculada.',
        },
        {
          titulo: 'Distingir com es mostren ambdós llistats de comanda',
          detalle:
            'Comissions de proveïdor mostra una línia per comanda amb la comissió fixa desada a la comanda. Comissions de treballadors mostra una línia per cada comissió de treballador (si una comanda té dos comissionistes, apareix dues vegades) indicant el % i la comissió sobre el total de la comanda.',
        },
        {
          titulo: 'Liquidar des de Comissions per albarà',
          detalle:
            'A /listados/comisiones-albaranes filtra per Des de, Fins a, Empresa emissora de l\'albarà i, a Més filtres, per Client, Proveïdor o Treballador. En prémer Generar veuràs dos blocs separats —Comissions de proveïdor i Comissions de comissionistes (Comissionista 1 i Comissionista 2)— amb la Condició (Import fix o %) i una taula resum final per liquidar sense barrejar ambdues parts.',
        },
        {
          titulo: 'Controlar Comandes pendents de lliurament',
          detalle:
            'A /listados/pedidos-pendientes-entrega filtra per Des de, Fins a, Empresa creadora, Situació (Totes les pendents, Lliurat en part o Sense albarà) i Referència del client. A Més filtres pots acotar per Data prevista, Client i Comanda, i prémer Generar.',
        },
        {
          titulo: 'Obrir el detall per producte d\'una comanda pendent',
          detalle:
            'A la taula de comandes pendents prem el botó Detall de qualsevol fila per veure a sota totes les seves línies amb Producte, Descripció, Zona, quantitat Demanada, Lliurada, Pendent i Import pendent. Des d\'aquest panell pots prémer Imprimir detall o Tancar.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Preparar la liquidació mensual de comissionistes per albarans servits',
          escenario:
            'A final de mes necessites pagar les comissions dels albarans lliurats sense duplicar comandes servides en diversos enviaments.',
          resultado:
            'A Comissions per albarà selecciona el mes a Des de i Fins a i prem Generar; cada albarà es compta una sola vegada, separat en bloc de proveïdors i bloc de comissionistes, llest per exportar a Excel o imprimir.',
        },
      ],
      consejos: [
        'Tots aquests informes comparteixen la barra superior amb Generar, Excel i Vista prèvia / Imprimir.',
        'A Comandes pendents de lliurament el càlcul té en compte tots els albarans associats a la comanda per obtenir la quantitat realment pendent.',
      ],
    },
    {
      id: 'listados-fiscal-iva-cobros-contable',
      titulo: 'Informe d\'IVA, cobraments per forma de pagament i comparativa comptable',
      resumen:
        'Obtén el desglossament fiscal de bases i quotes d\'IVA per document, revisa els cobraments agrupats per forma de pagament i compara saldos comptables entre dos exercicis o períodes.',
      rutas: [
        '/listados/informe-iva',
        '/listados/cobros-pagos-forma-pago',
        '/listados/comparativa-contable',
      ],
      etiquetas: [
        'iva',
        'informe iva',
        'bases',
        'quotes',
        'pdf',
        'lrod',
        'cobraments',
        'forma de pagament',
        'comparativa comptable',
        'comptes',
        'saldos',
      ],
      pasos: [
        {
          titulo: 'Configurar l\'Informe d\'IVA',
          detalle:
            'A /listados/informe-iva selecciona a Opcions l\'Estat (Tots, Comptabilitzats, No comptabilitzats, -, +, No enviades LROD) i el Format (Normal, Estès, Client o Estès ctb.). A Intervals indica Data des de/fins a i, si ho necessites, Botiga, Client (amb lupa), Origen, Tancament ses., Lloc (amb lupa), Sessió o Núm. factura.',
        },
        {
          titulo: 'Generar, previsualitzar en PDF i revisar el resum per tipus d\'IVA',
          detalle:
            'Prem Generar per carregar la taula amb columnes dinàmiques de Base i Quota per a cada tipus d\'IVA present en el període i el bloc inferior Resum per % IVA. Pots prémer Vista prèvia per obrir el PDF en una finestra emergent, Excel per descarregar el CSV o Imprimir.',
        },
        {
          titulo: 'Consultar Cobraments i pagaments per forma de pagament',
          detalle:
            'A /listados/cobros-pagos-forma-pago indica Des de, Fins a i opcionalment una Forma pagament (codi o lupa) i prem Generar informe. Veuràs una barra superior amb el total del període i el subtotal de cada forma de pagament, seguida del llistat per document, exportable amb Excel (CSV) o Imprimir.',
        },
        {
          titulo: 'Comparar saldos entre períodes a Comparativa comptable',
          detalle:
            'A /listados/comparativa-contable tria com Agrupar (Grup (3 dígits), Subgrup (4 dígits) o Compte complet), escriu opcionalment un Prefix (per exemple 6, 7 o 430), selecciona Període A des de/fins a i Període B des de/fins a, i prem Generar informe.',
        },
        {
          titulo: 'Revisar diferències comptables i exportar',
          detalle:
            'Comprova a la taula Deure A, Haver A, Saldo A, Saldo B, Diferència i Var. % juntament amb la barra de totals superiors, i exporta el quadre amb Excel (CSV) o Imprimir.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Preparar el tancament trimestral d\'IVA repercutit',
          escenario:
            'Necessites lliurar a l\'assessoria el detall de factures i tiquets del trimestre separats per tipus d\'IVA.',
          resultado:
            'A Informe d\'IVA introdueix les dates del trimestre, prem Generar per comprovar el Resum per % IVA i prem Vista prèvia per obtenir el PDF o Excel per enviar el fitxer CSV.',
        },
      ],
      consejos: [
        'Per utilitzar el botó Vista prèvia a Informe d\'IVA has de permetre les finestres emergents al navegador.',
        'A Informe d\'IVA, en indicar Client «Des de», el camp «Fins a» adopta automàticament el mateix codi.',
      ],
    },
    {
      id: 'listados-cuadro-mando-norma43-amortizaciones',
      titulo: 'Quadre de comandament financer, conciliació Norma 43 i amortitzacions',
      resumen:
        'Supervisa els principals indicadors econòmics del negoci, creua extractes bancaris en format CSB43 / Norma 43 amb factures i calcula quadres d\'amortització lineal amb assentaments suggerits.',
      rutas: [
        '/listados/cuadro-mando-financiero',
        '/listados/conciliacion-norma43',
        '/listados/amortizaciones',
      ],
      etiquetas: [
        'quadre de comandament',
        'financer',
        'kpi',
        'marge',
        'top clients',
        'norma 43',
        'csb43',
        'conciliació bancària',
        'extracte',
        'amortitzacions',
        'periodificacions',
      ],
      pasos: [
        {
          titulo: 'Consultar el Quadre de comandament financer',
          detalle:
            'En obrir /listados/cuadro-mando-financiero es carrega automàticament el període des de l\'inici de l\'any fins avui. Canvia les dates Des de i Fins a i prem Generar informe per actualitzar la barra de KPIs (Facturat, Compres, Marge est. i Tiquet mitjà), la taula d\'Evolució mensual, la Distribució per forma de pagament i el Top 10 clients.',
        },
        {
          titulo: 'Exportar l\'evolució mensual del quadre de comandament',
          detalle:
            'Utilitza Excel (CSV) per descarregar la taula d\'evolució mensual (Mes, Facturat, Compres i Marge estimat) o prem Imprimir per obtenir l\'informe en paper amb els KPIs a la capçalera.',
        },
        {
          titulo: 'Importar un extracte bancari a Conciliació bancària (Norma 43)',
          detalle:
            'A /listados/conciliacion-norma43 selecciona el teu fitxer bancari a Fitxer CSB43 / Norma 43 (.n43, .txt, .csb o .43) o prem Carregar exemple per provar el format. Ajusta Marge de dies (±) entre 0 i 60 dies (5 per defecte) i prem Conciliar.',
        },
        {
          titulo: 'Revisar moviments conciliats i pendents',
          detalle:
            'La pantalla mostra les dades del compte, el resum de Moviments, Conciliats, Pendents, Abonaments i Càrrecs, i la taula amb l\'estat de cada apunt i la Factura coincident trobada. Pots exportar el resultat amb Excel (CSV) o Imprimir.',
        },
        {
          titulo: 'Calcular quadres a Amortitzacions i periodificacions',
          detalle:
            'A /listados/amortizaciones completa els Paràmetres del bé: Descripció, Data inici, Valor adquisició (€), Valor residual (€), Vida útil (anys), Periodicitat (Anual o Mensual), Compte despesa i Compte acumulada. Prem Calcular quadre per obtenir la Base amortitzable, el Tipus anual i cada quota amb la seva Acumulada, Valor net i Assentament suggerit; exporta amb Excel (CSV) o Imprimir.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Conciliar els abonaments bancaris de la setmana amb les factures emeses',
          escenario:
            'Descarregues el fitxer .n43 del teu banc amb les transferències rebudes de clients.',
          resultado:
            'A Conciliació bancària (Norma 43) carregues el fitxer, deixes el marge en 5 dies i prems Conciliar; els abonaments que coincideixen amb factures apareixen marcats com a Conciliat amb el número de factura i client associats.',
        },
      ],
      consejos: [
        'Si el fitxer Norma 43 no conté registres de moviment (tipus 22), la taula avisarà que no s\'han trobat moviments.',
        'A Amortitzacions i periodificacions els assentaments mostrats són una proposta orientativa amb els comptes que indiquis al formulari; revisa\'ls abans de comptabilitzar-los.',
      ],
    },
    {
      id: 'listados-control-horario',
      titulo: 'Control horari i registre de jornada',
      resumen:
        'Registra les entrades i sortides diàries dels empleats amb observacions opcionals i consulta, imprimeix o exporta les jornades treballades en un període.',
      rutas: ['/listados/control-horario'],
      etiquetas: [
        'control horari',
        'fitxatge',
        'fitxar entrada',
        'fitxar sortida',
        'jornada',
        'empleats',
        'hores treballades',
      ],
      pasos: [
        {
          titulo: 'Seleccionar l\'empleat per fitxar',
          detalle:
            'A la barra superior de /listados/control-horario es precarrega el codi de venedor del lloc si està configurat. També pots escriure un altre codi a Empleat o seleccionar-lo amb el botó de lupa; el distintiu indicarà si està Fora de jornada o En jornada des de l\'hora d\'entrada.',
        },
        {
          titulo: 'Registrar entrada o sortida',
          detalle:
            'Afegeix si ho desitges un comentari a Observacions (fins a 50 caràcters, per exemple «torn matí») i prem Fitxar entrada si l\'empleat està fora de jornada, o Fitxar sortida si ja té una entrada oberta. El sistema confirmarà el registre i actualitzarà l\'estat.',
        },
        {
          titulo: 'Consultar el registre de jornades',
          detalle:
            'Al panell esquerre Consulta de jornades indica el rang Des de i Fins a (per defecte des del dia 1 del mes fins avui), deixa Empleat buit per veure\'ls tots o cerca\'n un de concret amb la lupa, i prem Generar informe.',
        },
        {
          titulo: 'Revisar totals i exportar el comunicat horari',
          detalle:
            'Comprova el nombre de jornades, el Total temps treballat i cada fila amb Entrada, Sortida (o «En curs» si encara no ha fitxat sortida), Durada, Obs. entrada i Obs. sortida. Utilitza Excel (CSV) o Imprimir per arxivar o lliurar el registre.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Treure el comunicat mensual d\'hores d\'un empleat',
          escenario:
            'En tancar el mes necessites imprimir el registre d\'entrades, sortides i total d\'hores treballades d\'un venedor.',
          resultado:
            'A Consulta de jornades selecciona el mes a Des de i Fins a, cerca l\'empleat amb la lupa, prem Generar informe i després Imprimir per obtenir el Registre de Control Horari amb el total d\'hores al peu.',
        },
      ],
      consejos: [
        'Si ja tenies una consulta visible en pantalla en prémer Fitxar entrada o Fitxar sortida, el llistat s\'actualitza automàticament amb el nou fitxatge.',
        'Revisa que no quedin jornades en estat «En curs» en finalitzar el dia perquè el càlcul de durada i del total d\'hores sigui exacte.',
      ],
    },
  ],
}
