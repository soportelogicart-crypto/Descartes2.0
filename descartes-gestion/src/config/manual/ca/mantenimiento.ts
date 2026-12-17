import type { CapituloManual } from '../types'

export const capituloMantenimiento: CapituloManual = {
  id: 'mantenimiento',
  numero: '2',
  titulo: 'Manteniment',
  descripcion:
    'Gestió de fitxes mestres: clients, asseguradores, centres administratius, proveïdors, articles, classificació, promocions, albarans periòdics, botigues, magatzems, llocs de treball, formes de pagament, impostos, treballadors, usuaris i rols.',
  guias: [
    {
      id: 'mant-clientes',
      titulo: 'Clients: fitxa, validació de NIF, compte comptable i historial',
      resumen:
        'Com localitzar, donar d\'alta i mantenir clients, validar-ne el NIF i l\'IBAN, sincronitzar el seu compte comptable i consultar-ne l\'historial i els consums.',
      rutas: ['/mantenimiento/clientes', '/mantenimiento/empresas'],
      etiquetas: [
        'clients',
        'empreses',
        'nif',
        'cif',
        'nie',
        'iban',
        'sepa',
        'compte comptable',
        '430',
        'sincronitzar',
        'historial',
        'comunicacions',
        'rgpd',
        'factura-e',
        'dir3',
        'carpeta',
      ],
      pasos: [
        {
          titulo: 'Cercar a la graella o crear un client nou',
          detalle:
            'Escriu sota les columnes Codi, Raó social, NIF, Telèfon o Codi postal per cercar a tota la base de dades (fins a 200 coincidències; prem Retorn per recarregar). La columna Botiga filtra sobre el que s\'ha carregat. Prem Nou per donar d\'alta un client o fes doble clic (o prem Fitxa) sobre una fila per obrir-ne el detall.',
        },
        {
          titulo: 'Omplir les dades obligatòries de capçalera',
          detalle:
            'A la capçalera de la fitxa completa els quatre camps obligatoris: Codi, Raó social, N.I.F. i Forma pagament. En sortir del camp N.I.F., l\'aplicació comprova si ja existeix un altre client actiu amb el mateix NIF i en valida el format sense bloquejar-te el desat si necessites actualitzar una altra dada.',
        },
        {
          titulo: 'Completar Dades Generals, Màrqueting i Facturació',
          detalle:
            'A Dades Generals registra l\'adreça fiscal i d\'enviament, IBAN/mandat SEPA, telèfons, correus específics (E-Mail, E-mail. Com., E-mail. Fac., E-mail. Alb.) i idioma de documents. A Màrqueting configura agents, comissionistes, logística, fidelització, tarifes, descomptes, la casella Autoritza comunicacions comercials i els codis DIR3 si activa Factura-e. A Facturació defineix el tractament fiscal, el límit de risc, IVA/recàrrec/IRPF, asseguradora i client de facturació.',
        },
        {
          titulo: 'Crear i sincronitzar el compte comptable',
          detalle:
            'A la pestanya Facturació, al costat de Compte comptable, prem Crear compte si el client encara no té un compte 430 assignat. Si després modifiques la raó social, el NIF, l\'adreça o la forma de pagament, prem Sincronitzar per actualitzar el compte al pla comptable.',
        },
        {
          titulo: 'Consultar l\'historial i utilitats de la barra superior',
          detalle:
            'Obre la pestanya Historial per revisar documents del client sense sortir de la fitxa. A la barra superior també disposes de Carpeta (a Descartes Electron, dins de la carpeta compartida), Estadística, Consum, Contactes, Interessos i Adreça (adreces addicionals), a més dels botons de navegació |< < > >|.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Actualitzar adreça fiscal i NIF amb reflex comptable',
          escenario:
            'Un client canvia el domicili fiscal i et demana que les pròximes factures i assentaments surtin amb les dades noves.',
          resultado:
            'Obres la fitxa, prems Modificar, actualitzes l\'adreça a Dades Generals, prems Desar i, a Facturació, prems Sincronitzar al costat de Compte comptable.',
        },
      ],
      consejos: [
        'Si l\'IBAN introduït no compleix el dígit de control o la longitud vàlida, l\'aplicació t\'avisarà abans de desar per evitar rebutjos SEPA.',
        'La ruta /mantenimiento/empresas està reservada i actualment apareix buida; les dades fiscals de la teva empresa i sucursals es gestionen a Manteniment > Botigues.',
        'Si obres Clients des d\'un encàrrec, apareix el botó Tornar a l\'encàrrec després de desar l\'alta.',
      ],
    },
    {
      id: 'mant-aseguradoras-centros-admin',
      titulo: 'Asseguradores i centres administratius (DIR3 / Factura-e)',
      resumen:
        'Manteniment de companyies asseguradores i de centres administratius DIR3 necessaris per emetre Factura-e a administracions públiques.',
      rutas: ['/mantenimiento/aseguradoras', '/mantenimiento/centros-administrativos'],
      etiquetas: [
        'asseguradores',
        'assegurança',
        'centres administratius',
        'dir3',
        'factura-e',
        'oficina comptable',
        'organ gestor',
        'unitat tramitadora',
        'organ proponent',
      ],
      pasos: [
        {
          titulo: 'Gestionar asseguradores',
          detalle:
            'A Asseguradores filtra sota cada columna o canvia el selector Actius / Tots / Inactius. Prem Nou o Fitxa per obrir el formulari i completar Codi, Nom, CIF, Adreça, Codi postal, Població, Província, Telèfon, Email i Actiu. També pots editar cel·les a la graella i prémer Desar.',
        },
        {
          titulo: 'Donar d\'alta centres administratius DIR3',
          detalle:
            'A Centres administratius utilitza la caixa de cerca o els filtres de columna per localitzar un centre, o prem Nou per crear-ne un. Tots els camps són obligatoris: Codi, Descripció, Adreça, C.Postal, Població, Província i País (codi de 3 lletres, per exemple ESP).',
        },
        {
          titulo: 'Aprofitar l\'autocompletat per codi postal',
          detalle:
            'A la fitxa d\'un centre administratiu, en escriure els 5 dígits de C.Postal s\'omplen automàticament Població i Província; si no es troba, els pots escriure manualment.',
        },
        {
          titulo: 'Vincular-los a la fitxa del client',
          detalle:
            'Un cop creats, assigna l\'Asseguradora a la pestanya Facturació del client i els centres administratius (Oficina comptable, Òrgan gestor, Unitat tramitadora i Òrgan proponent) a la pestanya Màrqueting del client amb Factura-e.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Preparar un client organisme públic per a Factura-e',
          escenario:
            'Un ajuntament et facilita els seus codis DIR3 per rebre factures electròniques.',
          resultado:
            'Dones d\'alta cada codi a Centres administratius i després els selecciones amb la lupa a la pestanya Màrqueting del client.',
        },
      ],
      consejos: [
        'A Centres administratius el codi no es pot modificar un cop desat el registre; revisa\'l abans de prémer Desar.',
        'L\'asseguradora indicada a la fitxa del client té prioritat sobre l\'asseguradora per defecte de la botiga en comandes i albarans nous.',
      ],
    },
    {
      id: 'mant-proveedores-y-ofertas',
      titulo: 'Proveïdors i ofertes de proveïdors',
      resumen:
        'Alta i manteniment de fitxes de proveïdors, sincronització del seu compte comptable i gestió de preus especials i escalats de compra.',
      rutas: ['/mantenimiento/proveedores', '/mantenimiento/oferta-proveedores'],
      etiquetas: [
        'proveidors',
        'compte comptable',
        '400',
        '410',
        'sincronitzar',
        'ofertes proveidors',
        'escalats',
        'descomptes compra',
        'sii',
      ],
      pasos: [
        {
          titulo: 'Cercar o crear un proveïdor',
          detalle:
            'A Proveïdors escriu a les columnes Codi, Raó social o NIF per cercar a tota la base (fins a 200 coincidències). Prem Nou per obrir una alta; si la numeració automàtica està activa, el programa assigna el següent codi disponible.',
        },
        {
          titulo: 'Omplir Dades Generals, Paràmetres i Comentaris',
          detalle:
            'A Dades Generals informa Raó social, NIF, Swift/IBAN, contacte, adreça fiscal i adreça de magatzem, telèfons i correus. A Paràmetres configura Tractament Fiscal, Cod. SII, IVA/Recàrrec/Imp. Agrari, Forma Pagament (obligatòria), Dies Pagament, els tres descomptes (Descompte, Dte 2, Dte 3), Mínim Sense Port., Coef. Transport, Cta. Ctb, Banc, A.E.C.O.C, Pas. Fitosanitari i Actiu. Utilitza Comentaris per a notes internes.',
        },
        {
          titulo: 'Sincronitzar compte comptable i consultar annexos',
          detalle:
            'Amb un compte assignat a Cta. Ctb, prem Sincronitzar per bolcar els canvis de la fitxa al pla comptable. Des de la barra superior també pots obrir Estadística, Contactes i Interessos.',
        },
        {
          titulo: 'Configurar ofertes i escalats a Oferta de proveïdors',
          detalle:
            'A Ofertes proveïdors filtra per Article, Proveïdor, Data inici o Data fi. Prem Nou o Fitxa per triar Article i Proveïdor (amb el botó lupa), definir el Període oferta (Data inici i Data final), fins a tres descomptes (Descompte, Dte 2, Dte 3) i la taula Escalats amb el preu especial base i fins a 8 trams d\'Unitats i Preu.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Registrar una tarifa escalada de compra per volum',
          escenario:
            'Un proveïdor ofereix un preu especial a partir de 50 unitats i un altre més baix a partir de 200 unitats durant el trimestre.',
          resultado:
            'Crees el registre a Ofertes proveïdors seleccionant article i proveïdor, indiques Data inici i Data final, i omples els trams 50 i 200 a Escalats abans de prémer Desar.',
        },
      ],
      consejos: [
        'A Ofertes proveïdors els camps Article i Proveïdor són obligatoris i queden bloquejats després de l\'alta; per canviar la parella crea una oferta nova i esborra l\'anterior.',
        'Valida que l\'IBAN i el Tractament Fiscal estiguin ben informats abans d\'emetre pagaments o traspassos comptables.',
      ],
    },
    {
      id: 'mant-articulos',
      titulo: 'Articles: catàleg, tarifes, EAN, escandall i estoc',
      resumen:
        'Gestió completa del catàleg de productes, preus, codis de barres, escandalls, impressió ràpida d\'etiquetes i consulta d\'estoc per magatzem.',
      rutas: ['/mantenimiento/articulos'],
      etiquetas: [
        'articles',
        'productes',
        'preus',
        'pvp',
        'tarifes',
        'costos',
        'codi de barres',
        'ean',
        'escandall',
        'etiquetes',
        'estoc',
        'escanejar',
        'sobres',
      ],
      pasos: [
        {
          titulo: 'Localitzar articles o obrir per escàner',
          detalle:
            'A la graella escriu sota Codi, Descripció, Família, Impost o Proveïdor habitual per cercar a tota la base (fins a 200 coincidències; Preu filtra en pantalla). També pots utilitzar la caixa Escanejar (codi o EAN + Retorn) per obrir directament la fitxa de l\'article.',
        },
        {
          titulo: 'Crear un article amb els seus camps obligatoris',
          detalle:
            'Prem Nou (o fes doble clic a la fila *) i completa els camps obligatoris: Codi, Descripció, Macrofamília, Família, Subfamília, Agrupació, Proveïdor i Impost.',
        },
        {
          titulo: 'Configurar pestanyes General, Tarifes, Paràmetres i Observacions',
          detalle:
            'Utilitza General per a classificació, resum d\'estoc, opcions d\'encàrrec i restaurant; Tarifes per a preus de venda per tarifa, unitats/preus especials i costos; Paràmetres per a mides, empaquetatge, bloquejos de compra/venda, estat i dades de planta/jardí; i Observacions per a notes.',
        },
        {
          titulo: 'Gestionar EAN, escandall, etiquetes i fitxa de planta',
          detalle:
            'Amb l\'article desat, utilitza la barra superior de la fitxa: Escandall (composició), Eans (múltiples codis de barres), Etiquetes (impressió ràpida), Fitxa (dades botàniques), Consulta (llistat per obrir altres fitxes) i Bloqueig (accés directe als bloquejos de la pestanya Paràmetres).',
        },
        {
          titulo: 'Revisar els panells laterals i marcar sobres en bloc',
          detalle:
            'Al lateral de la fitxa consulta Estoc per magatzem (estoc, pendent, mínim, òptim i estadística) i el resum de Tarifes. A la graella, el botó Marcar sobres / Bloquejar sobres habilita o bloqueja l\'edició ràpida de la casella de sobre.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Associar un segon codi de barres i imprimir etiquetes',
          escenario:
            'Arriba un lot del mateix producte amb un EAN nou del fabricant i necessites etiquetar-lo.',
          resultado:
            'Cerques l\'article amb Escanejar o per descripció, obres Eans a la barra de la fitxa per afegir el nou codi de barres i prems Etiquetes per llançar la impressió ràpida.',
        },
      ],
      consejos: [
        'Desa l\'article abans d\'obrir Escandall, Eans, Etiquetes o Fitxa (dades de planta), ja que requereixen que el codi existeixi a la base de dades.',
        'El botó Excepcions de la barra de fitxa figura marcat com a pendent de confirmació i no executa accions ara com ara.',
      ],
    },
    {
      id: 'mant-clasificacion-articulos',
      titulo: 'Classificació d\'articles: macrofamílies, famílies, subfamílies, agrupacions i activitats',
      resumen:
        'Estructura jeràrquica de classificació del catàleg d\'articles i taula d\'activitats comercials amb centre de cost.',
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
        'agrupacions',
        'activitats',
        'seccions',
        'subseccions',
        'centre de cost',
        'compte comptable',
        'id web',
      ],
      pasos: [
        {
          titulo: 'Crear la jerarquia de dalt a baix',
          detalle:
            'Dona d\'alta primer les Macrofamílies (Codi i Descripció), després les Famílies vinculades a la seva Macrofamília i, finalment, les Subfamílies vinculades a la seva Família. Crea també les Agrupacions (Codi i Descripció) que necessitis.',
        },
        {
          titulo: 'Completar dades comptables i web a Famílies i Subfamílies',
          detalle:
            'A la fitxa de Famílies i Subfamílies, dins de Dades addicionals, pots informar Compte Ctb., Id WEB (fins a Id WEB 4 a Subfamílies), Cta. Traspàs Entrada i Cta. Traspàs Sortida.',
        },
        {
          titulo: 'Mantenir el catàleg d\'Activitats',
          detalle:
            'A Activitats gestiona els codis d\'activitat comercial (assignables a clients a la seva pestanya Màrqueting), incloent-hi Codi, Descripció i el Centre de cost associat amb cerca per lupa.',
        },
        {
          titulo: 'Filtrar, llistar o navegar per fitxes',
          detalle:
            'Totes aquestes pantalles comparteixen graella amb filtres per columna, botó Llistat per imprimir/exportar, botons Nou, Fitxa i Eliminar, i barra de fitxa amb Modificar, Esborrar, Cercar, Desar, Cancel·lar i navegació |< < > >|.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Afegir una nova línia de producte al catàleg',
          escenario:
            'Començaràs a vendre una gamma nova i vols que els articles quedin ben classificats en informes i traspassos.',
          resultado:
            'Crees la Macrofamília (si no existeix), dones d\'alta la Família amb el seu Compte Ctb. i la Subfamília corresponent, i ja les pots seleccionar en crear els articles.',
        },
      ],
      consejos: [
        'Les pantalles Seccions (/mantenimiento/secciones) i Subseccions (/mantenimiento/subsecciones) mostren actualment un avís de secció pendent d\'implementar pròximament.',
        'Macrofamília, Família, Subfamília i Agrupació són obligatòries en donar d\'alta qualsevol article.',
      ],
    },
    {
      id: 'mant-ofertas-campanas-descuentos',
      titulo: 'Ofertes a clients, campanyes, interessos comercials i tipus de descompte',
      resumen:
        'Configuració de preus pactats per client, campanyes d\'informació o vals, etiquetes d\'interessos comercials i regles de descompte.',
      rutas: [
        '/mantenimiento/oferta-clientes',
        '/mantenimiento/campanas',
        '/mantenimiento/intereses-comerciales',
        '/mantenimiento/tipos-descuento',
        '/mantenimiento/tipos-calculo-fidelizacion',
      ],
      etiquetas: [
        'oferta clients',
        'preus especials',
        'campanyes',
        'vals',
        'mailings',
        'dia sense iva',
        'interessos comercials',
        'tipus de descompte',
        'regal',
        'fidelitzacio',
      ],
      pasos: [
        {
          titulo: 'Crear preus especials a Oferta de clients',
          detalle:
            'Prem Nou, tria Article i Client amb la lupa i indica el Preu especial i, si escau, fins a 8 trams a Escalats (Unitats i Preu). A la fitxa pots consultar el bloc Preus article (tarifes i cost amb IVA i sense IVA) i excloure fins a 10 botigues a Excloure l\'aplicació a les següents Empreses.',
        },
        {
          titulo: 'Configurar Campanyes d\'informació, vals o mailings',
          detalle:
            'A Campanyes tria el Tipus de Campanya (Informació, Vals o Mailings), defineix Descripció, Observacions i els blocs Paràmetres (Tipus d\'àmbit com Article, Família, Macrofamília, Subfamília, Nou Client o Total tiquet; Val Múltiple i Aplicar al client diversos), Dates (Data Inici, Data Final, Validesa des de i Fins a), Imports (Import Descompte, Import, Import mínim i Dia sense IVA) i Informar (Tipus avís, Avís múltiple i Literals).',
        },
        {
          titulo: 'Afegir clients a una campanya',
          detalle:
            'Al bloc Clients de la campanya prem Afegir línia (o Treure) i selecciona cada client amb la lupa per fer seguiment d\'Avís, Emès, Liquidat i Observació.',
        },
        {
          titulo: 'Definir regles a Tipus descompte i Interessos comercials',
          detalle:
            'A Tipus descompte crea regles per codi i Tipus (General, Articles amb arbre jeràrquic Macrofamília/Família/Subfamília/Article, Secció, Client, Proveïdor o Subsecció), indicant Període oferta, % Descompte, Interval d\'import (mínim i màxim), Regal (Article regal, Quantitat i Control d\'estoc) i Botigues excloses (fins a 10). A Interessos comercials mantén la llista de codis i descripcions que s\'assignen a clients i proveïdors.',
        },
        {
          titulo: 'Accedir a tipus de càlcul de fidelització',
          detalle:
            'La ruta /mantenimiento/tipos-calculo-fidelizacion redirigeix automàticament a Configuració > Fidelització (/configuracion/fidelizacion), on es gestionen les regles i motors d\'acumulació de fidelització.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Llançar un descompte per família amb exclusió d\'una botiga',
          escenario:
            'Vols aplicar un 10 % de descompte en una família concreta durant una setmana, excepte a la botiga outlet.',
          resultado:
            'A Tipus descompte crees una fitxa de tipus Articles, marques la família a l\'arbre, omples Data inici, Data final i % Descompte, afegeixes la botiga outlet a Botigues excloses i prems Desar.',
        },
      ],
      consejos: [
        'A Campanyes, les opcions de Val Múltiple, Aplicar al client diversos i el selector de Tipus només s\'activen quan el Tipus de Campanya és Vals.',
        'Recorda assignar el codi de Tipus descompte a la pestanya Màrqueting dels clients als quals vulguis aplicar-lo.',
      ],
    },
    {
      id: 'mant-albaranes-periodicos',
      titulo: 'Albarans periòdics: plantilles i generació recurrent',
      resumen:
        'Programació d\'albarans repetitius a partir de documents plantilla de Vendes, amb control de periodicitat, pausa i generació manual.',
      rutas: ['/mantenimiento/albaranes-periodicos'],
      etiquetas: [
        'albarans periodics',
        'recurrents',
        'quotes',
        'manteniments',
        'plantilla',
        'periodicitat',
        'generar ara',
      ],
      pasos: [
        {
          titulo: 'Revisar la botiga activa i les bases programades',
          detalle:
            'La pantalla mostra la Botiga activa i la graella amb client, raó social, document plantilla, estat, periodicitat, última generació, pròxima generació i import. Utilitza la barra de cerca o els filtres sota cada columna per localitzar una quota.',
        },
        {
          titulo: 'Donar d\'alta una nova base periòdica',
          detalle:
            'Prem Nova plantilla per crear un document nou a Vendes com a base, o prem Document existent per obrir el modal Registrar document existent, cercar un Pressupost o Albarà de Vendes (per Client, Tipus o Núm. document) i seleccionar la fila.',
        },
        {
          titulo: 'Definir periodicitat i data base',
          detalle:
            'Tria un Preset de periodicitat (Setmanal 7 dies, Mensual, Bimestral, Trimestral, Anual o Personalitzat… en dies) i la Data base (última generació). El programa calcula la Pròxima generació sumant mesos si el valor és múltiple de 30, o dies en cas contrari.',
        },
        {
          titulo: 'Editar, pausar, obrir plantilla o generar a l\'instant',
          detalle:
            'Amb una fila seleccionada pots prémer Editar (per canviar periodicitat, data base o Actiu), Pausar / Reprendre (atura la generació sense eliminar la base), Obrir plantilla (obre el document original a Vendes), Generar ara (crea l\'albarà al moment i mostra l\'enllaç Obrir a Vendes →) o Treure.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Programar una quota mensual de manteniment',
          escenario:
            'A un client se li factura el mateix servei cada mes a partir d\'un albarà ja creat a Vendes.',
          resultado:
            'Prems Document existent, selecciones aquell albarà, tries Preset Mensual, ajustes la Data base i prems Desar; quan correspongui, pots utilitzar Generar ara per emetre l\'albarà i obrir-lo a Vendes.',
        },
      ],
      consejos: [
        'Generar ara requereix permís de creació en facturació manual i que el document plantilla existeixi a Vendes.',
        'Si només vols aturar temporalment un servei recurrent, utilitza Pausar en lloc de Treure per conservar la configuració.',
      ],
    },
    {
      id: 'mant-tiendas-y-almacenes',
      titulo: 'Botigues i magatzems',
      resumen:
        'Configuració fiscal, operativa i de comptadors de cada botiga o sucursal, juntament amb el manteniment de magatzems d\'estoc.',
      rutas: ['/mantenimiento/tiendas', '/mantenimiento/almacenes'],
      etiquetas: [
        'botigues',
        'sucursals',
        'empresa',
        'sii',
        'comptadors',
        'series',
        'logo',
        'registre mercantil',
        'magatzems',
        'estoc web',
        'centre de cost',
      ],
      pasos: [
        {
          titulo: 'Filtrar i obrir la fitxa d\'una botiga',
          detalle:
            'A Botigues filtra per Codi, Nom, NIF, Població o Telèfon i selecciona Actius, Tots o Inactius. Prem Nou o Fitxa per obrir-ne el detall.',
        },
        {
          titulo: 'Configurar les cinc pestanyes de Botiga',
          detalle:
            'Completa Dades Generals (identificació, NIF, adreça, contacte, literals de documents i logotips/article d\'encàrrec), Facturació (SII, impostos, opcions d\'IVA, divises, descomptes, sèries i tarifes), Paràmetres (central, còpies, compres i llistats, estoc i venda, generació automàtica de codis, etiquetes i vals), Paràmetres II (textos i rutes) i Literals.',
        },
        {
          titulo: 'Revisar i ajustar Comptadors',
          detalle:
            'A la barra superior de la fitxa de botiga prem Comptadors per consultar o ajustar l\'últim número utilitzat en tiquets, albarans de compra i venda, traspassos, factures, factures diferides, rectificatives, comandes, codis de barres, clients i proveïdors.',
        },
        {
          titulo: 'Crear i configurar Magatzems',
          detalle:
            'A Magatzems dona d\'alta cada magatzem amb Codi numèric i Descripció obligatoris. A la seva fitxa marca les opcions que apliquin (Extern, Reserva directa, Central, Traspàs automàtic, Consolida estoc web, Despeses, Actiu) i informa el Centre de cost a la secció Comptabilitat.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Preparar una botiga nova amb el seu magatzem principal',
          escenario:
            'Obres un segon punt de venda amb estoc independent.',
          resultado:
            'Primer crees el magatzem a Magatzems, després dones d\'alta la sucursal a Botigues, li assignes aquell magatzem i en revises les sèries i els Comptadors abans de començar a vendre.',
        },
      ],
      consejos: [
        'Toca els Comptadors únicament si saps amb seguretat l\'últim número emès, per evitar salts o duplicats en la numeració.',
        'A Magatzems pots donar de baixa un magatzem actiu sense perdre\'n l\'històric consultant-lo després amb el filtre Inactius o Tots.',
      ],
    },
    {
      id: 'mant-puestos-y-parametros',
      titulo: 'Llocs de treball i paràmetres d\'aquest equip',
      resumen:
        'Definició de caixes i llocs de treball amb les seves impressores i perifèrics, i vinculació de l\'ordinador actual amb la seva empresa, lloc i magatzem.',
      rutas: ['/mantenimiento/puestos-trabajo', '/mantenimiento/puestos/parametros'],
      etiquetas: [
        'llocs',
        'llocs de treball',
        'caixes',
        'parametres lloc',
        'impressora',
        'tiquets',
        'calaix',
        'balanca',
        'datafon',
        'visor',
        'equip',
      ],
      pasos: [
        {
          titulo: 'Donar d\'alta o editar un lloc de treball',
          detalle:
            'A Llocs de treball filtra per Codi, Descripció o Botiga arqueig i prem Nou o Fitxa per obrir-ne el detall.',
        },
        {
          titulo: 'Configurar impressores, tiquet i perifèrics a Dades Generals',
          detalle:
            'A la pestanya Dades Generals assigna Botiga arqueig, impressora de Tiquets (impressora Windows), Slip / 2a impressora i Etiquetes, salt final, columnes i còpies. Ajusta Opcions tiquet (Tiquet automàtic, IVA inclòs, Calaix actiu), Perifèrics (visor client, calaix portamonedes, port balança, escàner, lector targetes, calaix electrònic), Assignació (tarifa, teclat, venedor i usuari) i Literals tiquet (1 al 9).',
        },
        {
          titulo: 'Ajustar impressores per document i opcions TPV a Dades Generals II',
          detalle:
            'A Dades Generals II configura l\'Assignació d\'impressores per a cada document (albarans, pressupostos, factures, rebuts, comandes i etiquetes), les Opcions (Retorn a caixer, Tancament automàtic, Mode tauleta, Ocultar menú al TPV i al restaurant) i Dades addicionals (datàfon, núm. terminal i Url QR).',
        },
        {
          titulo: 'Vincular aquest PC a Paràmetres del lloc',
          detalle:
            'Obre Paràmetres del lloc (/mantenimiento/puestos/parametros) per veure l\'Equip, Empresa, Lloc i Magatzem actius en aquest ordinador. Prem Configurar aquest equip o Reconfigurar aquest equip per canviar l\'assignació.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Canviar un portàtil de la botiga 01 a la caixa de la botiga 02',
          escenario:
            'Trasllades un equip de suport a una altra botiga i necessites que vengui i descompti estoc de la nova sucursal.',
          resultado:
            'Entres a Paràmetres del lloc, prems Reconfigurar aquest equip, selecciones l\'empresa/botiga 02 i el lloc corresponent, i confirmes.',
        },
      ],
      consejos: [
        'A Descartes Electron la configuració de l\'equip es desa al disc del PC (netejar la memòria cau no l\'esborra). En versió web es desa al servidor associada a l\'identificador d\'equip.',
        'Si actives Ocultar menú al TPV i al restaurant a Dades Generals II, la pantalla de TPV i restaurant s\'obrirà a pantalla completa sense menú lateral.',
      ],
    },
    {
      id: 'mant-formas-pago-impuestos',
      titulo: 'Formes de pagament i impostos',
      resumen:
        'Configuració de mitjans de cobrament i pagament, venciments, dades Factura-e i IBAN, així com tipus d\'IVA, recàrrec d\'equivalència i comptes comptables.',
      rutas: ['/mantenimiento/formas-pago', '/mantenimiento/impuestos'],
      etiquetas: [
        'formes de pagament',
        'cobrament',
        'pagament',
        'arqueig',
        'venciments',
        'factura-e',
        'iban',
        'impostos',
        'iva',
        'recarrec',
        'equivalencia',
        'exempt',
      ],
      pasos: [
        {
          titulo: 'Crear o revisar Formes de pagament',
          detalle:
            'A Formes de pagament filtra per Codi o Descripció i tria Actius, Tots o Inactius. Prem Nou o Fitxa i informa Codi i Descripció (obligatoris).',
        },
        {
          titulo: 'Definir venciments, arqueig i classificació',
          detalle:
            'A la pestanya Dades Generals ajusta Paràmetres (Abreviació, Canvi, N. de Decimals, N. Venciments, Dies Primer Vto., Dies Entre Vtos, Còpies Tiquet i Ordre), Opcions (com si compta per a arqueig) i Classificació (Tipus: Efectiu, Targeta, Xec, Transferència, Val o Altres; Agrupació; Cobrament o Pagament C/P/A; Compte Comptable i Nota).',
        },
        {
          titulo: 'Completar la pestanya Factura-e',
          detalle:
            'Si emets factura electrònica, obre la pestanya Factura-e i selecciona el codi oficial de Forma Pagament (del 01 Comptat al 19 Pagament mitjançant targeta) juntament amb l\'IBAN, entitat, oficina i adreça bancària quan escaigui (per exemple, en transferències).',
        },
        {
          titulo: 'Configurar tipus d\'IVA a Impostos',
          detalle:
            'A Impostos prem Nou o Fitxa i completa a Dades Generals el Codi, Descripció i % IVA (obligatoris), més % Rec (recàrrec d\'equivalència), Comptes comptables (Compte Ctb., Intr. Suport., Intr. Reper., Id WEB) i les caselles R.E. A.G I P., IVA EX. i Actiu.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Configurar transferència bancària per a Factura-e',
          escenario:
            'Necessites que les factures electròniques per transferència incloguin el codi 04 i el compte bancari de la teva empresa.',
          resultado:
            'Obres la forma de pagament Transferència, passes a la pestanya Factura-e, selecciones 04 - Transferència (compte de l\'empresa), omples l\'IBAN i prems Desar.',
        },
      ],
      consejos: [
        'Revisa que les formes de pagament de caixa (com efectiu o targeta) tinguin marcada l\'opció de comptar per a arqueig perquè quadri el tancament diari.',
        'A Impostos, si modifiques percentatges d\'un tipus ja utilitzat a l\'històric, és preferible crear un codi nou i deixar inactiu l\'antic.',
      ],
    },
    {
      id: 'mant-trabajadores-usuarios-roles',
      titulo: 'Treballadors, usuaris i rols de permisos',
      resumen:
        'Gestió del personal de botiga i comercials, definició de rols amb la seva matriu de permisos per mòdul i comptes d\'usuari amb accés multibotiga.',
      rutas: ['/mantenimiento/trabajadores', '/mantenimiento/usuarios', '/mantenimiento/roles'],
      etiquetas: [
        'treballadors',
        'venedors',
        'agents',
        'operaris',
        'tecnics',
        'comissions',
        'horari',
        'usuaris',
        'contrasenya',
        'rols',
        'permisos',
        'multibotiga',
      ],
      pasos: [
        {
          titulo: 'Crear Rols i assignar la seva matriu de permisos',
          detalle:
            'A Rols prem Nou, introdueix Codi i Nom, i desa el rol. Amb el rol ja creat, utilitza la matriu Permisos organitzada per blocs (Manteniment, Compres, Etiquetes, Vendes, Facturació, Llistats i TPV) per marcar les accions permeses o la casella Tots, i prem Desar permisos.',
        },
        {
          titulo: 'Donar d\'alta Usuaris i preferències personals',
          detalle:
            'A Usuaris prem Nou o Fitxa i omple els camps obligatoris: Codi, Nom, Rol i Contrasenya, més Actiu. Pots triar Idioma, Color de tema, si mostra les Ajudes del menú i marcar les botigues autoritzades a Altres botigues.',
        },
        {
          titulo: 'Registrar Treballadors vinculats a un usuari',
          detalle:
            'A Treballadors prem Nou o Fitxa i completa els camps obligatoris: Codi, Descripció/Nom, Usuari vinculat i almenys un tipus marcat (Agent, Venedor, Operari o Tècnic).',
        },
        {
          titulo: 'Completar comissions, targeta i torns del treballador',
          detalle:
            'A la fitxa del treballador pots afegir el seu percentatge de Comissió, contrasenya numèrica en l\'alta, número de Targeta, concepte de desquadrament (Con.Des), dos trams d\'horari (Hora inici / Hora final i Hora inici 2 / Hora final 2) i Observacions.',
        },
      ],
      ejemplos: [
        {
          titulo: 'Incorporar un nou caixer amb accés només a TPV i vendes',
          escenario:
            'Entra una persona nova a botiga que ha de cobrar a caixa però no veure facturació ni configuració.',
          resultado:
            'Verifiques o crees el rol Caixer a Rols amb permisos a TPV i Vendes i prems Desar permisos; després crees el seu compte a Usuaris amb aquell rol i, finalment, la seva fitxa a Treballadors marcant Venedor i vinculant-la a aquell usuari.',
        },
      ],
      consejos: [
        'A Rols, els canvis a la matriu de permisos es desen amb el botó Desar permisos (independent del botó Desar de les dades bàsiques del rol).',
        'A Treballadors la contrasenya introduïda en l\'alta ha de ser exclusivament numèrica.',
      ],
    },
  ],
}
