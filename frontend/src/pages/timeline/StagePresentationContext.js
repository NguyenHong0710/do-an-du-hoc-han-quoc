import { createContext, useContext } from 'react'

// Only the Admin progress tab opts in; portals inherit this context.
export const AdminStageContext = createContext(false)
export const useAdminStageUI = () => useContext(AdminStageContext)
