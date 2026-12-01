import { useContext } from 'react'
import { createPortal } from 'react-dom'
import { ManagementTitleContext } from './ManagementTitleContext.js'
import './management-page.css'

// Keep each page's title and accessible ID in one place, including standalone views.
export default function ManagementPageTitle({ children, ...props }) {
  const target = useContext(ManagementTitleContext)
  const heading = <h1 {...props}>{children}</h1>
  return target ? createPortal(heading, target) : heading
}
