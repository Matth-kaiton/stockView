import { useEffect } from 'react'
import type { FormInstance } from 'antd'
import { apiErrorMessage, violationsOf } from './api/client'

// Erreur d'API d'un formulaire : chaque violation 422 s'affiche sous son champ (form.setFields) ;
// renvoie le reste (autre erreur, violation sur un champ absent) pour un Alert, sinon null.
// `fields` doit être une constante (sinon l'effet tourne à chaque rendu).
export function useApiFormErrors(form: FormInstance, error: unknown, fields: readonly string[]): string | null {
  useEffect(() => {
    const violations = violationsOf(error)
    // toujours poser (listes vides comprises) : antd n'efface pas l'erreur d'un champ sans `rules`
    form.setFields(fields.map((name) => ({ name, errors: violations.filter((v) => v.propertyPath === name).map((v) => v.message) })))
  }, [form, error, fields])

  if (!error) return null
  const violations = violationsOf(error)
  if (violations.length === 0) return apiErrorMessage(error)
  const rest = violations.filter((v) => !fields.includes(v.propertyPath))
  return rest.length > 0 ? rest.map((v) => `${v.propertyPath}: ${v.message}`).join('\n') : null
}
