# The example module, a project of its own

`module-example` lies beside this project in the workspace, in the repository
`vereinshafen/module-example`, under AGPL-3.0. It is set up in milestone 1
once phase 04 of the core is built, and grows with every layer. Its first
requirements move into its own REQUIREMENTS.md then:

- The module shows every extension point of the core once [unit]
- The module is tested in its own repository against the unchanged
  application; its CI is the proof [none]
- A version tag in the repository produces the ZIP that is uploaded or
  unpacked into the modules directory. A run started by hand, without a tag
  and without a release, is the proof [none]
