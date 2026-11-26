import { createContext, useContext } from 'react'
export const AdminDocumentContext = createContext(false)
export const useAdminDocumentUI = () => useContext(AdminDocumentContext)
