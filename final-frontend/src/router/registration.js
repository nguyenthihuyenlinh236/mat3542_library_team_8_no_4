export function registrationRedirect(router, role) {
  if (role !== 'user') return null

  // A catch-all also resolves /user/profile, but its route record has a different path.
  const profile = '/user/profile'
  const record = router.resolve(profile).matched.at(-1)
  return record?.path === profile && !record.redirect ? profile : '/user'
}
