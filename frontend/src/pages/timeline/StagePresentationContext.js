import { createContext, useContext } from 'react'

// Presentation only, shared by dossier progress views; never grants role permissions.
export const AdminStageContext = createContext(false)
export const useAdminStageUI = () => useContext(AdminStageContext)
