import { createContext, useContext } from 'react';

const CatalogRecheckContext = createContext({
    blocked: false,
    confirmedRead: 0,
});

export const CatalogRecheckProvider = CatalogRecheckContext.Provider;

export function useCatalogRecheck() {
    return useContext(CatalogRecheckContext);
}
