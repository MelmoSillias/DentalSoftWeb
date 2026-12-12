const REFERRAL_LABELS = {
    'Reseaux sociaux': 'Réseaux sociaux',
    'Bouche a oreille': 'Bouche à oreille',
    'Bouche a bouche': 'Bouche à oreille',
    Recommandation: 'Recommandation',
    'Par un medecin': 'Par un médecin',
    Publicite: 'Publicité',
    Autres: 'Autres'
};

const INSURANCE_FIELD_LABELS = {
    societe: 'Société',
    assureNom: 'Nom assuré',
    assureNumero: 'N° assuré',
    beneficiaireNom: 'Bénéficiaire',
    beneficiaireNumero: 'N° bénéficiaire',
    sexe: 'Sexe assuré',
    souscripteur: 'Souscripteur',
    salarieNomPrenom: 'Salarié',
    salarieMatricule: 'Matricule salarié',
    patientNomPrenom: 'Patient',
    patientMatricule: 'Matricule patient',
    patientAge: 'Âge patient',
    patientSexe: 'Sexe patient',
    carteNumero: 'Carte N°',
    numeroPolice: 'N° police',
    titulaireNomPrenoms: 'Titulaire',
    assurePrincipalNom: 'Assuré principal',
    assurePrincipalTel: 'Tél. assuré principal',
    avenant: 'Avenant',
    numeroAssure: 'N° assuré',
    assureNomPrenom: 'Nom et prénom',
    assureNomPrenoms: 'Assuré',
    beneficiaireNomPrenoms: 'Bénéficiaire',
    beneficiaireMatricule: 'Matricule bénéficiaire',
    identifiant: 'Identifiant',
    nomPrenoms: 'Nom et prénoms'
};

export const referencementLabel = (value) => {
    const key = String(value || '').trim();
    if (!key) return '';
    return REFERRAL_LABELS[key] || key;
};

export const createdByLabel = (creator) => {
    if (!creator || typeof creator !== 'object') return '';
    return String(creator.fullname || creator.username || '').trim();
};

export const insuranceFormDataEntries = (formData) => {
    if (!formData || typeof formData !== 'object') return [];
    return Object.entries(formData)
        .filter(([, value]) => String(value || '').trim() !== '')
        .map(([key, value]) => ({ key, label: INSURANCE_FIELD_LABELS[key] || key, value: String(value) }));
};
